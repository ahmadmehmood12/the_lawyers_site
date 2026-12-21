# Munsifi: scheduled tasks, queue and cron jobs

This page lists everything the site does in the background (scheduled tasks, queued jobs and the court
scrapers' cron jobs), explains how each one works, and shows how to switch them on and check them on the
production server (Contabo + aaPanel).

| | Production |
|---|---|
| Site folder | `/www/wwwroot/munsifi.com` |
| PHP binary | `/www/server/php/83/bin/php` |
| Linux user that owns the site | `www` |
| Timezone | `APP_TIMEZONE=Asia/Karachi` (PKT) in `.env`; the server clock should be Asia/Karachi too |

---

## 1. Background work in short

The site needs **two background processes** besides the web server. Without them, pages still load,
but **no reminder, email, WhatsApp, push or app analytics event is ever sent.**

```
             ┌────────────────────────── cron (every minute) ──────────────────────────┐
             │  php artisan schedule:run                                                │
             │    └─ checks routes/console.php: "is anything due now?"                  │
             │         yes → runs that command (e.g. reminders:dispatch at 07:00)       │
             └───────────────────────────────┬──────────────────────────────────────────┘
                                             │ the command (or a web request) queues work
                                             ▼
                                   jobs table in MySQL (QUEUE_CONNECTION=database)
                                             │
             ┌───────────────────────────────▼──────────────────────────────────────────┐
             │  php artisan queue:work   (kept alive by Supervisor, never stops)        │
             │    └─ takes one job at a time: sends the email / WhatsApp / push,        │
             │       builds the PDF, posts app events to Google Analytics …             │
             │       fails → retried (3 tries) → then stored in failed_jobs             │
             └──────────────────────────────────────────────────────────────────────────┘

  Separately: OS cron runs the court-judgment scrapers (Python) once a night.
```

| Piece | What it is | Started by | If it is not running |
|---|---|---|---|
| **Scheduler** | Laravel's clock. `schedule:run` runs once a minute and starts any command that is due. The list of tasks is in `routes/console.php`. | A cron line (once per minute) | No daily reminders, cause lists, subscription expiry, cleanups |
| **Queue worker** | A long-running process that works through the `jobs` table. | Supervisor (restarts it if it stops) | Jobs pile up in `jobs`, nothing is delivered |
| **Scraper cron jobs** | Python scrapers that import court judgments through the site's API. | Their own cron lines | No new judgments |

**Why a queue?** Sending an email, a WhatsApp message or a PDF can take seconds. A web request (for example
"schedule hearing") only writes a small job row and returns at once. The worker does the slow part in the
background and retries if a provider is briefly down.

---

## 2. Scheduled tasks (Laravel scheduler)

Defined in [`routes/console.php`](routes/console.php). Check the live list on the server with
`php artisan schedule:list`.

| Command | When (PKT) | What it does | Sends (through the queue) |
|---|---|---|---|
| `reminders:cause-list` | Daily 07:00 | Each lawyer gets today's cause list (hearings + appointments) with the diary page PDF. | `DailyCauseList` (email, WhatsApp, push, in-app) |
| `reminders:dispatch` | Daily 07:00 | Morning reminders for upcoming hearings and appointments, using the reminder offsets (days before) set per organisation. Includes the clients' hearing-day reminder. | `HearingReminder`, `AppointmentReminder` |
| `reminders:dispatch --slot=evening` | Daily 19:00 | Clients' reminders for tomorrow ("please confirm and be on time"). | `HearingReminder`, `AppointmentReminder` |
| `subscriptions:expire` | Every hour (:00) | Ends subscriptions whose period is over; the organisation falls back to the default plan. | `PlanExpired` |
| `subscriptions:remind` | Daily 10:00 | Emails organisation owners 3 days before a free trial ends (once per subscription). | `TrialEnding` |
| `queue:prune-failed --hours=720` | Daily 00:00 | Deletes failed jobs older than 30 days from `failed_jobs`. | — |
| `activitylog:clean` | 1st of each month 00:00 | Deletes audit-log entries older than 365 days (`config/activitylog.php`). | — |
| `model:prune` (PageVisit) | Daily 03:30 | Deletes first-party page-visit rows older than `ANALYTICS_RETENTION_DAYS` (800). | — |
| `disposable:update` | Weekly, Sunday 00:00 | Refreshes the list of throw-away email domains refused at sign-up. | — |
| `judgments:optimize-search-index` | Sunday 04:00 | Compacts the judgment full-text search index (`OPTIMIZE TABLE judgment_pages`). | — |

Notes
- The reminder and index tasks use `withoutOverlapping()` (a second run waits until the first finishes) and
  `onOneServer()` (only one server runs them, which matters only if you ever add a second server). Both use cache
  locks, which work with `CACHE_STORE=database`.
- Tasks without an explicit timezone use `APP_TIMEZONE` (Asia/Karachi).
- **Manual commands (not scheduled):** `php artisan judgments:fill-citations` (fills missing reported citations
  from PDF file names), `php artisan api:document-web-bridge` (regenerates API docs; for developers).
- Run one task by hand (it really sends): `php artisan reminders:dispatch`. Pretend another date:
  `php artisan reminders:dispatch --date=2026-12-20`, `php artisan reminders:cause-list --date=2026-12-20`.

---

## 3. Queued work (the queue worker)

Connection: `QUEUE_CONNECTION=database`: jobs wait in the `jobs` table, failures go to `failed_jobs`. One
queue (`default`). A job that is not finished after `retry_after` = 90 s (`config/queue.php`) is handed out
again, so a job must finish within that time. The worker's `--timeout` (60 s by default) stops it first.

### What is queued

**Every user notification.** All of them extend `App\Notifications\PlatformNotification`, which implements
`ShouldQueue` (3 tries). Each one goes out on the channels the user allowed (in-app, email, WhatsApp, push):

| Notification | Triggered by |
|---|---|
| `HearingReminder`, `AppointmentReminder` | `reminders:dispatch` (07:00, 19:00) |
| `DailyCauseList` | `reminders:cause-list` (07:00) |
| `HearingUpdated` | A hearing scheduled, rescheduled, cancelled or given an outcome (`HearingChanged` event → `NotifyHearingParticipants` listener, after the database commit) |
| `AppointmentUpdated` | An appointment booked, confirmed, declined, rescheduled or cancelled |
| `NewMessage` | A new chat message |
| `PaymentReceived` | A payment recorded on an invoice |
| `OneTimeCode` | The 6-digit email verification / password-reset code |
| `Welcome` | The email address is verified |
| `ClientPortalInvitation`, `TeamInvitation` | A client invited to the portal; a team member invited |
| `VerificationStatusChanged` | A lawyer's Bar Council verification approved or rejected |
| `ArticleModerated`, `ReviewPublished` | An article approved or rejected; a client review published |
| `SupportMessageReceived` | A message arrives in the support / feedback inbox |
| `PlanActivated`, `PlanChanged`, `PlanExpired`, `PlanPaymentReceived`, `PlanPaymentRejected`, `TrialEnding` | Subscription and billing changes; `subscriptions:expire` and `subscriptions:remind` |

PDF attachments (case file, appointment slip, cause list) are built inside the job, only when a channel actually
sends.

**Google Analytics events from the mobile app:** `App\Jobs\SendGoogleAnalyticsEvents` posts the app's screen
views and actions to the GA4 Measurement Protocol (Admin, Settings, Google Analytics). 3 tries, waits 30 s, then
120 s.

**Not queued (sent at once):** the admin "Send test" buttons (`notifyNow`) and webhook handling.

### Useful queue commands

```bash
php artisan queue:work --once          # process one job in the foreground (shows errors on screen)
php artisan queue:failed               # list failed jobs with their error
php artisan queue:retry all            # put every failed job back on the queue (or: queue:retry <uuid>)
php artisan queue:forget <uuid>        # delete one failed job
php artisan queue:flush                # delete ALL failed jobs
php artisan queue:restart              # tell running workers to finish their job and restart (load new code)
php artisan queue:monitor database:default --max=100   # warns when more than 100 jobs are waiting
```

How many jobs are waiting (MySQL): `SELECT COUNT(*) FROM jobs;`. A number that keeps growing means no worker
is running.

---

## 4. Cron jobs outside Laravel: court scrapers

Each scraper in `judgements-scrapers/<court>-scraper/` is a Python program with its own `.venv`, `.env` (import
URL + `JUDGMENTS_IMPORT_TOKEN`) and `storage/` (state, `scraper.lock`, `cron.log`). It reads the court website and
posts each judgment to `POST /api/judgments/import`. A run also backfills missing PDFs or text. The lock file
stops two runs of the same scraper overlapping. Setup details: `judgements-scrapers/<court>-scraper/README.md`.

Suggested times (PKT). The live ones are in `crontab -l` / `crontab -u www -l` on the server:

```cron
0 2 * * *   cd /www/wwwroot/munsifi.com/judgements-scrapers/lhc-scraper && .venv/bin/python scraper.py >> storage/cron.log 2>&1
0 2 * * *   cd /www/wwwroot/munsifi.com/judgements-scrapers/phc-scraper && .venv/bin/python scraper.py >> storage/cron.log 2>&1
0 2 * * *   cd /www/wwwroot/munsifi.com/judgements-scrapers/shc-scraper && .venv/bin/python scraper.py >> storage/cron.log 2>&1
30 2 * * *  cd /www/wwwroot/munsifi.com/judgements-scrapers/ihc-scraper && .venv/bin/python scraper.py >> storage/cron.log 2>&1
0 3 * * *   cd /www/wwwroot/munsifi.com/judgements-scrapers/bhc-scraper && .venv/bin/python scraper.py >> storage/cron.log 2>&1
30 3 * * *  cd /www/wwwroot/munsifi.com/judgements-scrapers/fcc-scraper && .venv/bin/python scraper.py >> storage/cron.log 2>&1
45 3 * * *  cd /www/wwwroot/munsifi.com/judgements-scrapers/fsc-scraper && .venv/bin/python scraper.py >> storage/cron.log 2>&1
```

`sc-scraper` (Supreme Court) imports from search pages saved by hand (the court's search has a reCAPTCHA), so
run it manually after saving new pages; a nightly line is optional. Spread the start times so heavy runs do not
overlap with the 03:30 cleanup and the Sunday 04:00 index task.

Deploys never touch the scrapers' `.venv`, `.env`, `storage/` or their cron lines (`docs/Deployment/CI-CD-Contabo.md`).

> **Not part of this site:** the social-media publishing and comment-reply workflows run in n8n on their own
> schedule (`docs/Marketing/n8n/MUNSIFI-N8N-SETUP.md`). They do not need the Laravel scheduler or queue.

---

## 5. Switching it on in production (Contabo + aaPanel)

Do this once per server. After that, deploys keep it running by themselves.

### 5.1 Check `.env` first

```dotenv
APP_TIMEZONE=Asia/Karachi
QUEUE_CONNECTION=database     # not "sync" (sync makes every request wait for emails/WhatsApp)
CACHE_STORE=database          # scheduler locks (withoutOverlapping, onOneServer) live here
```

After editing `.env`, re-run the deploy (GitHub → Actions → CI/CD → Run workflow) or run
`php artisan config:cache`, because the config is cached.

Set the server clock to Pakistan time too (the scraper cron lines use it):
`timedatectl set-timezone Asia/Karachi` (aaPanel → Terminal, as root).

### 5.2 The scheduler: one cron line, every minute

**Option A: aaPanel UI.** aaPanel → **Cron** → *Add Task*:

| Field | Value |
|---|---|
| Type of Task | Shell Script |
| Name of Task | `Munsifi scheduler` |
| Period | `N Minutes`, `1` |
| Execute user | `www` (if your aaPanel shows this field) |
| Script content | see below |

```bash
cd /www/wwwroot/munsifi.com && /www/server/php/83/bin/php artisan schedule:run >> /dev/null 2>&1
```

If your aaPanel has **no "Execute user" field**, the task runs as root, and files it creates in `storage/`
(logs, cache) become root-owned. The site (user `www`) then gets "Permission denied" errors. In that case use
this script content instead:

```bash
su -s /bin/sh www -c 'cd /www/wwwroot/munsifi.com && /www/server/php/83/bin/php artisan schedule:run >> /dev/null 2>&1'
```

**Option B: the www user's crontab** (aaPanel → Terminal, as root):

```bash
crontab -u www -e
# add this line, save, quit:
* * * * * cd /www/wwwroot/munsifi.com && /www/server/php/83/bin/php artisan schedule:run >> /dev/null 2>&1
```

Use **one** of the two options, not both: two cron lines would each run the scheduler every minute.
`withoutOverlapping` protects the reminder tasks, but the rest would run twice.

### 5.3 The queue worker: Supervisor keeps it alive

**Option A: aaPanel UI.** aaPanel → **App Store** → install **Supervisor Manager** → *Settings* →
*Add Daemon*:

| Field | Value |
|---|---|
| Name | `laravel-worker` (the name already used on the production server) |
| Run User | `www` |
| Run Dir | `/www/wwwroot/munsifi.com` |
| Start Command | `/www/server/php/83/bin/php artisan queue:work database --sleep=3 --tries=3 --backoff=60 --max-time=3600` |
| Processes | `2` (as on production; `1` is enough for a quiet site) |

**Option B: a Supervisor config file** `/etc/supervisor/conf.d/laravel-worker.conf`. aaPanel's Supervisor
Manager may keep its files elsewhere, so use only one of the two options. To find the file that defines the
existing worker: `grep -rl "laravel-worker" /etc/supervisor/ /etc/supervisord* /www/server/panel/plugin/supervisor/ 2>/dev/null`.

```ini
[program:laravel-worker]
command=/www/server/php/83/bin/php /www/wwwroot/munsifi.com/artisan queue:work database --sleep=3 --tries=3 --backoff=60 --max-time=3600
directory=/www/wwwroot/munsifi.com
user=www
numprocs=2
process_name=%(program_name)s_%(process_num)02d
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=3600
redirect_stderr=true
stdout_logfile=/www/wwwroot/munsifi.com/storage/logs/queue-worker.log
```

```bash
supervisorctl reread && supervisorctl update && supervisorctl status
```

> **This server runs other sites' workers too** (bloom, broadsheet, daily, tribune…). Only ever stop, start or
> restart this site's group: `supervisorctl stop laravel-worker:*`, `supervisorctl start laravel-worker:*`,
> `supervisorctl restart laravel-worker:*`. Never use `stop all`, `start all` or `restart all`.
> `laravel-worker` is a generic name; to confirm it is Munsifi's: `ps -o args= -p <pid>` (pid from
> `supervisorctl status`) must show `/www/wwwroot/munsifi.com/artisan queue:work`.

What the flags mean:
- `--tries=3 --backoff=60`: a failed job is retried up to 3 times, 60 s apart (notifications set their own
  3 tries; the analytics job waits 30 s, then 120 s).
- `--max-time=3600`: the worker restarts itself every hour, which keeps memory low. Supervisor starts it again.
- `--sleep=3`: when the queue is empty, check again after 3 s.

### 5.4 Deploys

`.github/deploy/release.sh` runs `php artisan queue:restart` on every deploy. Workers finish their current job and
exit, and Supervisor starts them again with the new code. The scheduler needs nothing, because each minute
starts a fresh PHP process.

### 5.5 Check that everything runs

```bash
cd /www/wwwroot/munsifi.com
PHP=/www/server/php/83/bin/php

$PHP artisan schedule:list                 # every task with its next run time
crontab -u www -l                          # the scheduler line (Option B), or aaPanel → Cron → Logs (Option A)
supervisorctl status                       # laravel-worker:laravel-worker_00 and _01 … RUNNING
ps aux | grep "queue:work" | grep -v grep  # the worker process
$PHP artisan queue:failed                  # should be empty, or old
tail -n 50 storage/logs/laravel.log        # errors from tasks and jobs
```

End-to-end test: Admin → Notifications → **Test all** (or Admin → Settings → Email → *Send test email*). With
the worker running, the email arrives within seconds.

### 5.6 Watch it in the admin panel

Admin → Platform → **Scheduler & Queue** (`/admin/scheduler`, needs `settings.manage`) shows real recorded data:
whether the scheduler is ticking (every `schedule:run` is noted), each task's last run, status, duration, output and
next run, missed runs, queue workers online (heartbeat every 30 s), jobs waiting / delayed / in progress, every job
attempt with its duration, and failed jobs with **Retry**, **Retry all** and **Delete**.

History starts when this version is deployed: tasks show "No run recorded yet" until their first run, and workers
appear after the deploy's `queue:restart`. Run history is pruned nightly by `model:prune` (task runs 90 days, job
attempts 14 days).

---

## 6. Running it on your computer (development)

```bash
composer run dev                # web server + Vite + a queue listener (queue:listen --tries=1)
php artisan schedule:work       # in a second terminal: the scheduler, checks every minute
```

Or without `composer run dev`: `php artisan queue:work` in one terminal and `php artisan schedule:work` in
another. `queue:listen` reloads code on every job (handy while editing); `queue:work` is faster but needs a
restart after code changes.

---

## 7. Troubleshooting

| Symptom | Check | Fix |
|---|---|---|
| No reminders at 07:00 | `schedule:list`; aaPanel → Cron → Log; `SELECT COUNT(*) FROM jobs` | Cron line missing or wrong user → 5.2. Jobs waiting → worker down → 5.3 |
| Jobs stay in `jobs` | `supervisorctl status`; `storage/logs/queue-worker.log` | `supervisorctl restart laravel-worker:*` |
| Jobs in `failed_jobs` | `php artisan queue:failed` (shows the exception) | Fix the cause (SMTP, WhatsApp token, FCM key in Admin → Settings), then `php artisan queue:retry all` |
| "Permission denied" on `storage/logs` | `ls -l storage/logs` | `chown -R www:www storage bootstrap/cache`; run cron and worker as `www` |
| Tasks run at the wrong hour | `date` on the server, `APP_TIMEZONE` | `timedatectl set-timezone Asia/Karachi`, `php artisan config:cache` |
| A task "is still running" and never starts again | a lock left after a crash | `php artisan schedule:clear-cache` |
| Old code still runs in the worker after a manual change | — | `php artisan queue:restart` |
| A scraper did not run | `judgements-scrapers/<court>-scraper/storage/cron.log`; `storage/scraper.lock` | A held lock means a run is still busy; a 401 means `JUDGMENTS_IMPORT_TOKEN` differs from the site's `.env` |
| Admin → Scheduler & Queue says "The scheduler has stopped" | `crontab -u www -l`; aaPanel → Cron → Log | The cron line from 5.2 is missing or failing |
| Admin → Scheduler & Queue shows no workers online | `supervisorctl status` | `supervisorctl restart laravel-worker:*` (5.3) |
| App screens missing in Google Analytics | Admin → Settings → Google Analytics (mobile: Tracking); `queue:failed` | The app events need the queue worker and the Measurement Protocol API secret |
