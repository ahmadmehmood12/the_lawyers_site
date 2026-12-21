<?php

namespace App\Services\Monitoring;

use App\Models\QueueJobRun;
use App\Models\QueueWorker;
use App\Models\ScheduledTaskRun;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Cron\CronExpression;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Read side of Admin, Scheduler & Queue: the tasks defined in routes/console.php with their real run
 * history (BackgroundWorkRecorder), the live `jobs` / `failed_jobs` tables and the worker heartbeats.
 */
class BackgroundWorkReport
{
    /** The scheduler counts as running when `schedule:run` started within this many seconds. */
    public const SCHEDULER_ALIVE_SECONDS = 150;

    /** A run still "running" after this long most likely died without reporting (server restart, kill). */
    public const STALE_RUN_MINUTES = 120;

    /** Grace after a due time before a run with no record counts as missed. */
    private const MISSED_GRACE_MINUTES = 5;

    private ?Collection $tasks = null;

    /** @return array<string, mixed> */
    public function kpis(): array
    {
        $tasks = $this->tasks();
        $tick = Cache::get(BackgroundWorkRecorder::SCHEDULER_TICK_KEY);
        $since = now()->subDay();

        $taskRuns = ScheduledTaskRun::query()->where('started_at', '>=', $since)->whereIn('status', ['success', 'failed'])
            ->selectRaw('COUNT(*) AS total, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS failed, AVG(duration_ms) AS avg_ms', ['failed'])
            ->first();

        $jobRuns = QueueJobRun::query()->where('started_at', '>=', $since)
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS processed, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS failed, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS released, AVG(CASE WHEN status = ? THEN duration_ms END) AS avg_ms, MAX(duration_ms) AS max_ms', ['processed', 'failed', 'released', 'processed'])
            ->first();

        $workers = QueueWorker::query()->whereNull('stopped_at')->where('last_seen_at', '>=', now()->subSeconds(QueueWorker::ONLINE_WITHIN_SECONDS))->count();

        return [
            'scheduler' => [
                'last_tick' => $tick,
                'running' => $tick !== null && CarbonImmutable::parse($tick)->gt(now()->subSeconds(self::SCHEDULER_ALIVE_SECONDS)),
            ],
            'tasks' => [
                'defined' => $tasks->count(),
                'healthy' => $tasks->where('health', 'ok')->count(),
                'failing' => $tasks->where('health', 'failing')->count(),
                'missed' => $tasks->where('health', 'missed')->count(),
            ],
            'task_runs_24h' => [
                'total' => (int) ($taskRuns->total ?? 0),
                'failed' => (int) ($taskRuns->failed ?? 0),
                'avg_ms' => $taskRuns->avg_ms !== null ? (int) round((float) $taskRuns->avg_ms) : null,
            ],
            'workers' => [
                'online' => $workers,
                'last_seen' => QueueWorker::query()->max('last_seen_at') ? CarbonImmutable::parse(QueueWorker::query()->max('last_seen_at'))->toIso8601String() : null,
            ],
            'queue' => $this->queueState(),
            'jobs_24h' => [
                'processed' => (int) ($jobRuns->processed ?? 0),
                'failed' => (int) ($jobRuns->failed ?? 0),
                'released' => (int) ($jobRuns->released ?? 0),
                'avg_ms' => $jobRuns->avg_ms !== null ? (int) round((float) $jobRuns->avg_ms) : null,
                'max_ms' => $jobRuns->max_ms !== null ? (int) $jobRuns->max_ms : null,
            ],
            'failed_jobs' => $this->failedJobsQuery()?->count(),
            'last_job_at' => ($last = QueueJobRun::query()->max('started_at')) ? CarbonImmutable::parse($last)->toIso8601String() : null,
        ];
    }

    /**
     * Every task in routes/console.php with its schedule, last run and 7/30-day figures.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function tasks(): Collection
    {
        if ($this->tasks !== null) {
            return $this->tasks;
        }

        $events = $this->scheduledEvents();
        $keys = $events->map(fn (ScheduledEvent $event) => BackgroundWorkRecorder::taskKey($event))->unique()->values();

        $lastRuns = ScheduledTaskRun::query()
            ->whereIn('id', ScheduledTaskRun::query()->selectRaw('MAX(id)')->whereIn('task', $keys)->where('status', '!=', 'skipped')->groupBy('task'))
            ->get()->keyBy('task');

        $lastSuccess = ScheduledTaskRun::query()->whereIn('task', $keys)->where('status', 'success')
            ->selectRaw('task, MAX(started_at) AS at')->groupBy('task')->pluck('at', 'task');

        $week = ScheduledTaskRun::query()->whereIn('task', $keys)->where('started_at', '>=', now()->subDays(7))
            ->selectRaw('task, COUNT(*) AS runs, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS failures, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS skipped', ['failed', 'skipped'])
            ->groupBy('task')->get()->keyBy('task');

        $durations = ScheduledTaskRun::query()->whereIn('task', $keys)->where('status', 'success')->where('started_at', '>=', now()->subDays(30))
            ->selectRaw('task, AVG(duration_ms) AS avg_ms, MAX(duration_ms) AS max_ms')->groupBy('task')->get()->keyBy('task');

        // History starts when the recorder was deployed: earlier due times are not "missed".
        $firstRecord = ScheduledTaskRun::query()->min('started_at');
        $monitoringSince = $firstRecord ? CarbonImmutable::parse($firstRecord) : null;

        return $this->tasks = $events->map(function (ScheduledEvent $event) use ($lastRuns, $lastSuccess, $week, $durations, $monitoringSince) {
            $key = BackgroundWorkRecorder::taskKey($event);
            $timezone = $event->timezone instanceof \DateTimeZone ? $event->timezone->getName() : ($event->timezone ?: config('app.timezone'));
            [$previousDue, $nextDue] = $this->dueTimes($event->getExpression(), $timezone);
            $last = $lastRuns->get($key);

            return [
                'key' => $key,
                'description' => $event->description,
                'expression' => $event->getExpression(),
                'frequency' => self::describeExpression($event->getExpression()),
                'timezone' => $timezone,
                'without_overlapping' => (bool) $event->withoutOverlapping,
                'on_one_server' => (bool) $event->onOneServer,
                'next_due' => $nextDue?->toIso8601String(),
                'previous_due' => $previousDue?->toIso8601String(),
                'last_run' => $last ? $this->presentTaskRun($last) : null,
                'last_success_at' => isset($lastSuccess[$key]) ? CarbonImmutable::parse($lastSuccess[$key])->toIso8601String() : null,
                'runs_7d' => (int) ($week->get($key)->runs ?? 0),
                'failures_7d' => (int) ($week->get($key)->failures ?? 0),
                'skipped_7d' => (int) ($week->get($key)->skipped ?? 0),
                'avg_ms' => isset($durations[$key]) && $durations[$key]->avg_ms !== null ? (int) round((float) $durations[$key]->avg_ms) : null,
                'max_ms' => isset($durations[$key]) && $durations[$key]->max_ms !== null ? (int) $durations[$key]->max_ms : null,
                'health' => $this->health($last, $previousDue, $monitoringSince),
            ];
        })->values();
    }

    /** Distinct task names in the run history (for the filter), including tasks since removed. */
    public function taskNames(): Collection
    {
        return $this->tasks()->pluck('key')->merge(ScheduledTaskRun::query()->distinct()->pluck('task'))->unique()->sort()->values();
    }

    /** @param  array{task?: string|null, status?: string|null, search?: string|null}  $filters */
    public function taskRuns(array $filters): LengthAwarePaginator
    {
        return ScheduledTaskRun::query()
            ->when($filters['task'] ?? null, fn ($q, $task) => $q->where('task', $task))
            ->when(in_array($filters['status'] ?? null, ScheduledTaskRun::STATUSES, true), fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['search'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('task', 'like', "%{$s}%")->orWhere('description', 'like', "%{$s}%")->orWhere('exception', 'like', "%{$s}%")))
            ->orderByDesc('id')
            ->paginate(25)->withQueryString()
            ->through(fn (ScheduledTaskRun $run) => $this->presentTaskRun($run, withOutput: true));
    }

    /** @param  array{job?: string|null, status?: string|null, queue?: string|null, search?: string|null}  $filters */
    public function jobRuns(array $filters): LengthAwarePaginator
    {
        return QueueJobRun::query()
            ->when($filters['job'] ?? null, fn ($q, $job) => $q->where('job', $job))
            ->when($filters['queue'] ?? null, fn ($q, $queue) => $q->where('queue', $queue))
            ->when(in_array($filters['status'] ?? null, QueueJobRun::STATUSES, true), fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['search'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('job', 'like', "%{$s}%")->orWhere('uuid', 'like', "{$s}%")->orWhere('exception', 'like', "%{$s}%")))
            ->orderByDesc('id')
            ->paginate(25)->withQueryString()
            ->through(fn (QueueJobRun $run) => [
                'id' => $run->id,
                'uuid' => $run->uuid,
                'job' => $run->job,
                'job_short' => class_basename($run->job),
                'connection' => $run->connection,
                'queue' => $run->queue,
                'attempt' => $run->attempt,
                'status' => $this->staleAware($run->status, $run->started_at, 'processing'),
                'started_at' => $run->started_at?->toIso8601String(),
                'finished_at' => $run->finished_at?->toIso8601String(),
                'duration_ms' => $run->duration_ms,
                'exception' => $run->exception,
                'host' => $run->host,
            ]);
    }

    /**
     * Per job class over the last 7 days: attempts, failures, average and slowest duration.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function jobTypes(): Collection
    {
        return QueueJobRun::query()->where('started_at', '>=', now()->subDays(7))
            ->selectRaw('job, COUNT(*) AS runs, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS failed, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS released, AVG(CASE WHEN status = ? THEN duration_ms END) AS avg_ms, MAX(duration_ms) AS max_ms, MAX(started_at) AS last_at', ['failed', 'released', 'processed'])
            ->groupBy('job')->orderByDesc('runs')->limit(50)->get()
            ->map(fn ($row) => [
                'job' => $row->job,
                'job_short' => class_basename($row->job),
                'runs' => (int) $row->runs,
                'failed' => (int) $row->failed,
                'released' => (int) $row->released,
                'avg_ms' => $row->avg_ms !== null ? (int) round((float) $row->avg_ms) : null,
                'max_ms' => $row->max_ms !== null ? (int) $row->max_ms : null,
                'last_at' => $row->last_at ? CarbonImmutable::parse($row->last_at)->toIso8601String() : null,
            ]);
    }

    /** @return Collection<int, string> */
    public function jobNames(): Collection
    {
        return QueueJobRun::query()->distinct()->orderBy('job')->pluck('job');
    }

    /** @return Collection<int, string> */
    public function queueNames(): Collection
    {
        return QueueJobRun::query()->whereNotNull('queue')->distinct()->orderBy('queue')->pluck('queue');
    }

    /** @return Collection<int, array<string, mixed>> */
    public function workers(): Collection
    {
        // Workers restart every hour (--max-time=3600) under a new pid: keep the list to recent processes, live ones first.
        return QueueWorker::query()->where('last_seen_at', '>=', now()->subHours(6))
            ->orderByRaw('CASE WHEN stopped_at IS NULL THEN 0 ELSE 1 END')->orderByDesc('last_seen_at')->limit(20)->get()
            ->map(fn (QueueWorker $worker) => [
                'id' => $worker->id,
                'host' => $worker->host,
                'pid' => $worker->pid,
                'connection' => $worker->connection,
                'queue' => $worker->queue,
                'jobs_processed' => $worker->jobs_processed,
                'started_at' => $worker->started_at?->toIso8601String(),
                'last_seen_at' => $worker->last_seen_at?->toIso8601String(),
                'stopped_at' => $worker->stopped_at?->toIso8601String(),
                'online' => $worker->isOnline(),
            ]);
    }

    /**
     * Waiting work per queue straight from the `jobs` table (database queue driver only).
     *
     * @return array<string, mixed>
     */
    public function queueState(): array
    {
        $connection = (string) config('queue.default');
        $driver = (string) config("queue.connections.{$connection}.driver");
        $state = ['connection' => $connection, 'driver' => $driver, 'available' => $driver === 'database', 'pending' => null, 'delayed' => null, 'reserved' => null, 'oldest_pending_at' => null, 'queues' => []];

        if ($driver !== 'database') {
            return $state;
        }

        try {
            $table = $this->jobsTable($connection);
            $now = now()->getTimestamp();
            $rows = (clone $table)
                ->selectRaw('queue, SUM(CASE WHEN reserved_at IS NULL AND available_at <= ? THEN 1 ELSE 0 END) AS pending, SUM(CASE WHEN reserved_at IS NULL AND available_at > ? THEN 1 ELSE 0 END) AS delayed, SUM(CASE WHEN reserved_at IS NOT NULL THEN 1 ELSE 0 END) AS reserved, MIN(CASE WHEN reserved_at IS NULL AND available_at <= ? THEN available_at END) AS oldest', [$now, $now, $now])
                ->groupBy('queue')->get();
        } catch (Throwable $e) {
            report($e);

            return ['available' => false] + $state;
        }

        $oldest = $rows->pluck('oldest')->filter()->min();

        return [
            ...$state,
            'pending' => (int) $rows->sum('pending'),
            'delayed' => (int) $rows->sum('delayed'),
            'reserved' => (int) $rows->sum('reserved'),
            'oldest_pending_at' => $oldest ? CarbonImmutable::createFromTimestamp((int) $oldest, config('app.timezone'))->toIso8601String() : null,
            'queues' => $rows->map(fn ($row) => [
                'queue' => $row->queue,
                'pending' => (int) $row->pending,
                'delayed' => (int) $row->delayed,
                'reserved' => (int) $row->reserved,
                'oldest_pending_at' => $row->oldest ? CarbonImmutable::createFromTimestamp((int) $row->oldest, config('app.timezone'))->toIso8601String() : null,
            ])->sortByDesc('pending')->values()->all(),
        ];
    }

    /** @param  array{search?: string|null, queue?: string|null}  $filters */
    public function failedJobs(array $filters): ?LengthAwarePaginator
    {
        $query = $this->failedJobsQuery();
        if (! $query) {
            return null;
        }

        return $query
            ->when($filters['queue'] ?? null, fn ($q, $queue) => $q->where('queue', $queue))
            ->when($filters['search'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('payload', 'like', '%'.addcslashes($s, '%_\\').'%')->orWhere('exception', 'like', '%'.addcslashes($s, '%_\\').'%')->orWhere('uuid', 'like', "{$s}%")))
            ->orderByDesc('id')
            ->paginate(25, ['id', 'uuid', 'connection', 'queue', 'payload', 'exception', 'failed_at'])->withQueryString()
            ->through(function ($row) {
                $payload = json_decode((string) $row->payload, true) ?: [];
                $exception = (string) $row->exception;

                return [
                    'id' => $row->uuid ?? (string) $row->id,
                    'uuid' => $row->uuid ?? null,
                    'job' => $payload['displayName'] ?? ($payload['job'] ?? '—'),
                    'job_short' => class_basename((string) ($payload['displayName'] ?? ($payload['job'] ?? '—'))),
                    'connection' => $row->connection,
                    'queue' => $row->queue,
                    'attempts' => $payload['attempts'] ?? null,
                    'message' => Str::limit(trim(Str::before($exception, "\n")), 300),
                    // The first lines of the trace only: enough to find the failing line, nothing from the job's data.
                    'trace' => Str::limit(implode("\n", array_slice(explode("\n", $exception), 0, 12)), 3000),
                    'failed_at' => $row->failed_at ? CarbonImmutable::parse($row->failed_at)->toIso8601String() : null,
                ];
            });
    }

    /**
     * Daily task runs (success / failed) for the last 14 days and hourly job attempts for the last 24 hours.
     *
     * @return array{task_days: array<int, array<string, mixed>>, job_hours: array<int, array<string, mixed>>}
     */
    public function charts(): array
    {
        $days = collect(range(13, 0))->map(fn (int $ago) => now()->subDays($ago)->format('Y-m-d'));
        $taskRows = ScheduledTaskRun::query()->where('started_at', '>=', now()->subDays(13)->startOfDay())
            ->selectRaw('SUBSTR(started_at, 1, 10) AS day, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS success, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS failed', ['success', 'failed'])
            ->groupBy('day')->get()->keyBy('day');

        $hours = collect(range(23, 0))->map(fn (int $ago) => now()->subHours($ago)->format('Y-m-d H'));
        $jobRows = QueueJobRun::query()->where('started_at', '>=', now()->subHours(23)->startOfHour())
            ->selectRaw('SUBSTR(started_at, 1, 13) AS hour, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS processed, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS failed, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS released', ['processed', 'failed', 'released'])
            ->groupBy('hour')->get()->keyBy('hour');

        return [
            'task_days' => $days->map(fn (string $day) => ['date' => $day, 'success' => (int) ($taskRows->get($day)->success ?? 0), 'failed' => (int) ($taskRows->get($day)->failed ?? 0)])->all(),
            'job_hours' => $hours->map(fn (string $hour) => ['hour' => $hour.':00', 'processed' => (int) ($jobRows->get($hour)->processed ?? 0), 'failed' => (int) ($jobRows->get($hour)->failed ?? 0), 'released' => (int) ($jobRows->get($hour)->released ?? 0)])->all(),
        ];
    }

    /** "0 7 * * *" → "Daily at 07:00"; anything unusual is returned as the cron expression. */
    public static function describeExpression(string $expression): string
    {
        $parts = preg_split('/\s+/', trim($expression)) ?: [];
        if (count($parts) !== 5) {
            return $expression;
        }

        [$minute, $hour, $dayOfMonth, $month, $dayOfWeek] = $parts;
        $isNumber = fn (string $value) => ctype_digit($value);
        $time = fn () => sprintf('%02d:%02d', (int) $hour, (int) $minute);
        $days = [__('Sunday'), __('Monday'), __('Tuesday'), __('Wednesday'), __('Thursday'), __('Friday'), __('Saturday')];

        return match (true) {
            $expression === '* * * * *' => __('Every minute'),
            str_starts_with($minute, '*/') && $hour === '*' && $dayOfMonth === '*' && $month === '*' && $dayOfWeek === '*' => __('Every :n minutes', ['n' => substr($minute, 2)]),
            $minute === '0' && $hour === '*' && $dayOfMonth === '*' && $month === '*' && $dayOfWeek === '*' => __('Every hour'),
            $isNumber($minute) && $hour === '*' && $dayOfMonth === '*' && $month === '*' && $dayOfWeek === '*' => __('Hourly at :minute minutes past', ['minute' => $minute]),
            $isNumber($minute) && $isNumber($hour) && $dayOfMonth === '*' && $month === '*' && $dayOfWeek === '*' => __('Daily at :time', ['time' => $time()]),
            $isNumber($minute) && $isNumber($hour) && $dayOfMonth === '*' && $month === '*' && $isNumber($dayOfWeek) => __('Weekly on :day at :time', ['day' => $days[(int) $dayOfWeek % 7], 'time' => $time()]),
            $isNumber($minute) && $isNumber($hour) && $isNumber($dayOfMonth) && $month === '*' && $dayOfWeek === '*' => __('Monthly on day :day at :time', ['day' => $dayOfMonth, 'time' => $time()]),
            default => $expression,
        };
    }

    /** @return Collection<int, ScheduledEvent> */
    private function scheduledEvents(): Collection
    {
        // routes/console.php is only loaded by the console kernel; load it in this web request too.
        app(ConsoleKernel::class)->bootstrap();

        return collect(app(Schedule::class)->events());
    }

    /** @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null} */
    private function dueTimes(string $expression, string $timezone): array
    {
        try {
            $cron = new CronExpression($expression);
            $now = now()->setTimezone($timezone);
            $appZone = config('app.timezone');

            return [
                CarbonImmutable::instance($cron->getPreviousRunDate($now, 0, true))->setTimezone($appZone),
                CarbonImmutable::instance($cron->getNextRunDate($now))->setTimezone($appZone),
            ];
        } catch (Throwable) {
            return [null, null];
        }
    }

    /** ok | running | failing | missed | waiting (no run recorded yet) */
    private function health(?ScheduledTaskRun $last, ?CarbonImmutable $previousDue, ?CarbonImmutable $monitoringSince): string
    {
        $dueAndPassed = $previousDue && $previousDue->lt(now()->subMinutes(self::MISSED_GRACE_MINUTES));
        $dueSinceMonitoring = $dueAndPassed && $monitoringSince && $previousDue->gte($monitoringSince->subMinute());
        $ranForThatDue = $last && $previousDue && $last->started_at->gte($previousDue->subMinute());

        if ($last && $last->status === 'running' && $last->started_at->gt(now()->subMinutes(self::STALE_RUN_MINUTES))) {
            return 'running';
        }

        if ($dueSinceMonitoring && ! $ranForThatDue) {
            return 'missed';
        }

        if ($last && in_array($this->staleAware($last->status, $last->started_at, 'running'), ['failed', 'interrupted'], true)) {
            return 'failing';
        }

        return $last ? 'ok' : 'waiting';
    }

    /** A run that never reported its end is shown as "interrupted" instead of running forever. */
    private function staleAware(string $status, ?CarbonInterface $startedAt, string $runningStatus): string
    {
        return $status === $runningStatus && $startedAt && $startedAt->lt(now()->subMinutes(self::STALE_RUN_MINUTES)) ? 'interrupted' : $status;
    }

    /** @return array<string, mixed> */
    private function presentTaskRun(ScheduledTaskRun $run, bool $withOutput = false): array
    {
        return [
            'id' => $run->id,
            'task' => $run->task,
            'description' => $run->description,
            'expression' => $run->expression,
            'status' => $this->staleAware($run->status, $run->started_at, 'running'),
            'started_at' => $run->started_at?->toIso8601String(),
            'finished_at' => $run->finished_at?->toIso8601String(),
            'duration_ms' => $run->duration_ms,
            'exit_code' => $run->exit_code,
            'exception' => $run->exception,
            'host' => $run->host,
        ] + ($withOutput ? ['output' => $run->output] : []);
    }

    private function jobsTable(string $connection): Builder
    {
        $settings = config("queue.connections.{$connection}");

        return $this->connection($settings['connection'] ?? null)->table($settings['table'] ?? 'jobs');
    }

    private function failedJobsQuery(): ?Builder
    {
        $failed = config('queue.failed');
        if (! in_array($failed['driver'] ?? null, ['database', 'database-uuids'], true)) {
            return null;
        }

        try {
            return $this->connection($failed['database'] ?? null)->table($failed['table'] ?? 'failed_jobs');
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    private function connection(?string $name): Connection
    {
        return DB::connection($name);
    }
}
