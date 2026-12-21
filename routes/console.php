<?php

use App\Models\PageVisit;
use App\Models\QueueJobRun;
use App\Models\QueueWorker;
use App\Models\ScheduledTaskRun;
use Illuminate\Support\Facades\Schedule;

/*
| Scheduler (docs/Deployment/Deployment-Guide.md): run `php artisan schedule:work`
| or a cron for `schedule:run`, plus a queue worker for notifications.
*/
// Reminders (docs/Features/Notifications-Guide.md): 07:00 lawyers' cause list + morning reminders (clients' hearing-day
// reminder); 19:00 clients' reminders for tomorrow ("please confirm and be on time"). Each carries its PDF.
Schedule::command('reminders:cause-list')->description("Lawyers' daily cause list")->dailyAt('07:00')->timezone('Asia/Karachi')->withoutOverlapping()->onOneServer();
Schedule::command('reminders:dispatch')->description('Morning hearing reminders')->dailyAt('07:00')->timezone('Asia/Karachi')->withoutOverlapping()->onOneServer();
Schedule::command('reminders:dispatch', ['--slot' => 'evening'])->description("Evening reminders for tomorrow's hearings")->dailyAt('19:00')->timezone('Asia/Karachi')->withoutOverlapping()->onOneServer();
Schedule::command('subscriptions:expire')->description('Expire ended subscriptions')->hourly()->withoutOverlapping();
Schedule::command('subscriptions:remind')->description('Subscription renewal reminders')->dailyAt('10:00')->timezone('Asia/Karachi')->withoutOverlapping();
Schedule::command('queue:prune-failed --hours=720')->description('Delete failed jobs older than 30 days')->daily();
Schedule::command('activitylog:clean')->description('Clean old audit log entries')->monthly();
Schedule::command('model:prune', ['--model' => [PageVisit::class, ScheduledTaskRun::class, QueueJobRun::class, QueueWorker::class]])->description('Prune old visits and monitoring history')->dailyAt('03:30');
Schedule::command('disposable:update')->description('Update the disposable email domain list')->weekly();

// Compact the judgment full-text search index (judgment_pages.body) once a week at a quiet hour.
// MySQL keeps every index current on each insert; this only merges the FULLTEXT index's pieces and
// clears entries marked deleted by re-indexing. See docs/Database/Judgment-Search-Indexes.md.
Schedule::command('judgments:optimize-search-index')->description('Compact the judgment search index')->weeklyOn(0, '04:00')->timezone('Asia/Karachi')->withoutOverlapping()->onOneServer();
