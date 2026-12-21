<?php

namespace App\Services\Monitoring;

use App\Models\QueueJobRun;
use App\Models\QueueWorker;
use App\Models\ScheduledTaskRun;
use Closure;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Events\ScheduledBackgroundTaskFinished;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobReleasedAfterException;
use Illuminate\Queue\Events\Looping;
use Illuminate\Queue\Events\WorkerStopping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

/**
 * Records what the scheduler and the queue workers actually did, for Admin, Scheduler & Queue.
 *
 * Listens to Laravel's own scheduler and queue events (registered in AppServiceProvider) and is a
 * singleton, so a run's start and finish meet in one long-lived process (schedule:run, queue:work).
 * Every write is guarded: monitoring must never fail a job or a scheduled task.
 */
class BackgroundWorkRecorder
{
    /** Cache key holding the time of the last `schedule:run` (the cron or `schedule:work` tick). */
    public const SCHEDULER_TICK_KEY = 'monitoring:scheduler:last_tick';

    /** Seconds between two heartbeats of the same worker. */
    private const WORKER_BEAT_SECONDS = 30;

    /** Characters kept of a run's output and of an exception. */
    private const TEXT_LIMIT = 4000;

    /** @var array<int, array{id: int, started: float, output: string|null}> keyed by spl_object_id of the schedule event */
    private array $taskRuns = [];

    /** @var array<int, array{id: int, started: float}> keyed by spl_object_id of the queue job */
    private array $jobRuns = [];

    private ?float $lastWorkerBeat = null;

    private int $jobsSinceBeat = 0;

    /**
     * The task's command line as written in routes/console.php: "reminders:dispatch --slot=evening".
     * Independent of the PHP binary, which differs between the CLI and PHP-FPM.
     */
    public static function taskKey(ScheduledEvent $event): string
    {
        if ($event instanceof CallbackEvent) {
            return Str::limit($event->description ?: $event->getSummaryForDisplay(), 180, '');
        }

        $command = (string) $event->command;
        if (preg_match('/artisan[\'"]?\s+(.+)$/s', $command, $match)) {
            $command = $match[1];
        }

        return Str::limit(trim(preg_replace('/\s+/', ' ', str_replace(['"', "'"], '', $command))), 180, '');
    }

    public function schedulerTick(CommandStarting $event): void
    {
        if ($event->command !== 'schedule:run') {
            return;
        }

        $this->safely(fn () => Cache::forever(self::SCHEDULER_TICK_KEY, now()->toIso8601String()));
    }

    public function taskStarting(ScheduledTaskStarting $event): void
    {
        $this->safely(function () use ($event): void {
            $task = $event->task;
            $output = null;

            // Commands write to /dev/null by default; send this run's output to a file we read back on finish.
            if (! $task instanceof CallbackEvent && ! $task->runInBackground && $task->output === $task->getDefaultOutput()) {
                $directory = storage_path('logs/schedule');
                File::ensureDirectoryExists($directory);
                $output = $directory.'/run-'.Str::random(16).'.log';
                $task->output = $output;
                $task->shouldAppendOutput = false;
            }

            $run = ScheduledTaskRun::query()->create([
                'task' => self::taskKey($task),
                'description' => $task->description ? Str::limit($task->description, 250, '') : null,
                'expression' => $task->getExpression(),
                'timezone' => $task->timezone instanceof \DateTimeZone ? $task->timezone->getName() : ($task->timezone ?: config('app.timezone')),
                'status' => 'running',
                'started_at' => now(),
                'host' => $this->host(),
            ]);

            $this->taskRuns[spl_object_id($task)] = ['id' => $run->id, 'started' => microtime(true), 'output' => $output];
        });
    }

    public function taskFinished(ScheduledTaskFinished $event): void
    {
        $this->safely(function () use ($event): void {
            $task = $event->task;
            $run = $this->taskRuns[spl_object_id($task)] ?? null;
            if (! $run) {
                return;
            }

            if ($task->runInBackground) {
                return; // finished later, in ScheduledBackgroundTaskFinished
            }

            $status = match (true) {
                $task->skippedBecauseOverlapping => 'skipped',
                $task->exitCode === null || $task->exitCode === 0 => 'success',
                default => 'failed',
            };

            ScheduledTaskRun::query()->whereKey($run['id'])->update([
                'status' => $status,
                'finished_at' => now(),
                'duration_ms' => (int) round((microtime(true) - $run['started']) * 1000),
                'exit_code' => $task->exitCode,
                'output' => $this->readOutput($run['output']),
                'exception' => $task->skippedBecauseOverlapping ? __('The previous run was still going, so this one was skipped (without overlapping).') : null,
            ]);

            if ($status !== 'failed') {
                unset($this->taskRuns[spl_object_id($task)]);
            }
        });
    }

    public function taskFailed(ScheduledTaskFailed $event): void
    {
        $this->safely(function () use ($event): void {
            $key = spl_object_id($event->task);
            $run = $this->taskRuns[$key] ?? null;
            unset($this->taskRuns[$key]);

            $values = [
                'status' => 'failed',
                'finished_at' => now(),
                'exit_code' => $event->task->exitCode,
                'exception' => $this->clip(class_basename($event->exception).': '.$event->exception->getMessage()),
            ];

            if ($run) {
                $values['duration_ms'] = (int) round((microtime(true) - $run['started']) * 1000);
                // On a non-zero exit code, taskFinished has already stored the output.
                if (($output = $this->readOutput($run['output'])) !== null) {
                    $values['output'] = $output;
                }
                ScheduledTaskRun::query()->whereKey($run['id'])->update($values);

                return;
            }

            ScheduledTaskRun::query()->create($values + [
                'task' => self::taskKey($event->task),
                'expression' => $event->task->getExpression(),
                'started_at' => now(),
                'duration_ms' => $event->runtime !== null ? (int) round($event->runtime * 1000) : null,
                'host' => $this->host(),
            ]);
        });
    }

    public function taskSkipped(ScheduledTaskSkipped $event): void
    {
        $this->safely(fn () => ScheduledTaskRun::query()->create([
            'task' => self::taskKey($event->task),
            'description' => $event->task->description ? Str::limit($event->task->description, 250, '') : null,
            'expression' => $event->task->getExpression(),
            'status' => 'skipped',
            'started_at' => now(),
            'finished_at' => now(),
            'duration_ms' => 0,
            'exception' => __('Skipped by the scheduler (paused, a condition was not met, or it already ran on another server).'),
            'host' => $this->host(),
        ]));
    }

    public function backgroundTaskFinished(ScheduledBackgroundTaskFinished $event): void
    {
        $this->safely(function () use ($event): void {
            $run = ScheduledTaskRun::query()->where('task', self::taskKey($event->task))->where('status', 'running')->latest('started_at')->first();
            if (! $run) {
                return;
            }

            $run->update([
                'status' => ($event->task->exitCode ?? 0) === 0 ? 'success' : 'failed',
                'finished_at' => now(),
                'duration_ms' => (int) round($run->started_at->diffInMilliseconds(now())),
                'exit_code' => $event->task->exitCode,
            ]);
        });
    }

    public function jobProcessing(JobProcessing $event): void
    {
        $this->safely(function () use ($event): void {
            $job = $event->job;
            $run = QueueJobRun::query()->create([
                'uuid' => $job->uuid(),
                'job' => $this->jobName($job),
                'connection' => (string) $event->connectionName,
                'queue' => $job->getQueue(),
                'attempt' => max(1, (int) $job->attempts()),
                'status' => 'processing',
                'started_at' => now(),
                'host' => $this->host(),
            ]);

            $this->jobRuns[spl_object_id($job)] = ['id' => $run->id, 'started' => microtime(true)];
        });
    }

    public function jobProcessed(JobProcessed $event): void
    {
        $this->jobsSinceBeat++;

        $this->finishJob($event->job, match (true) {
            $event->job->hasFailed() => 'failed',
            $event->job->isReleased() => 'released',
            default => 'processed',
        });
    }

    public function jobFailed(JobFailed $event): void
    {
        $this->finishJob($event->job, 'failed', $event->exception, (string) $event->connectionName);
    }

    public function jobReleased(JobReleasedAfterException $event): void
    {
        $this->finishJob($event->job, 'released', $event->exception);
    }

    /** Worker heartbeat: at most one write per worker every 30 seconds. */
    public function workerLooping(Looping $event): void
    {
        if ($this->lastWorkerBeat !== null && microtime(true) - $this->lastWorkerBeat < self::WORKER_BEAT_SECONDS) {
            return;
        }

        $this->lastWorkerBeat = microtime(true);
        $this->beat((string) $event->connectionName, (string) $event->queue);
    }

    public function workerStopping(WorkerStopping $event): void
    {
        $this->beat((string) ($event->connectionName ?? config('queue.default')), (string) ($event->queue ?? ''), stopped: true);
    }

    private function beat(string $connection, string $queue, bool $stopped = false): void
    {
        $this->safely(function () use ($connection, $queue, $stopped): void {
            $worker = QueueWorker::query()->firstOrNew(['host' => $this->host(), 'pid' => (int) getmypid()]);
            if (! $worker->exists || $worker->stopped_at !== null) {
                // A reused pid is a new process: start its counters again.
                $worker->fill(['started_at' => now(), 'jobs_processed' => 0, 'stopped_at' => null]);
            }

            $worker->fill([
                'connection' => $connection,
                'queue' => Str::limit($queue, 180, ''),
                'jobs_processed' => $worker->jobs_processed + $this->jobsSinceBeat,
                'last_seen_at' => now(),
                'stopped_at' => $stopped ? now() : null,
            ])->save();

            $this->jobsSinceBeat = 0;
        });
    }

    private function finishJob(Job $job, string $status, ?Throwable $exception = null, ?string $connection = null): void
    {
        $this->safely(function () use ($job, $status, $exception, $connection): void {
            $key = spl_object_id($job);
            $run = $this->jobRuns[$key] ?? null;

            $values = ['status' => $status, 'finished_at' => now()];
            if ($exception) {
                $values['exception'] = $this->clip(class_basename($exception).': '.$exception->getMessage());
            }

            if (! $run) {
                // Failed before it was picked up (e.g. too many attempts) or outside a worker.
                QueueJobRun::query()->create($values + [
                    'uuid' => $job->uuid(),
                    'job' => $this->jobName($job),
                    'connection' => $connection ?? (string) $job->getConnectionName(),
                    'queue' => $job->getQueue(),
                    'attempt' => max(1, (int) $job->attempts()),
                    'started_at' => now(),
                    'duration_ms' => 0,
                    'host' => $this->host(),
                ]);

                return;
            }

            $values['duration_ms'] = (int) round((microtime(true) - $run['started']) * 1000);
            $query = QueueJobRun::query()->whereKey($run['id']);

            // JobFailed arrives before JobProcessed: keep "failed" and its exception.
            if ($status !== 'failed') {
                $query->where('status', '!=', 'failed');
            }

            $query->update($values);

            if ($status !== 'failed' || $job->hasFailed()) {
                unset($this->jobRuns[$key]);
            }
        });
    }

    private function jobName(Job $job): string
    {
        return Str::limit((string) $job->resolveName(), 180, '');
    }

    private function readOutput(?string $path): ?string
    {
        if (! $path || ! is_file($path)) {
            return null;
        }

        $size = filesize($path) ?: 0;
        $text = $size > 0 ? (string) file_get_contents($path, false, null, max(0, $size - self::TEXT_LIMIT)) : '';
        @unlink($path);

        $text = trim(preg_replace('/\e\[[\d;]*m/', '', $text) ?? '');

        return $text === '' ? null : $text;
    }

    private function clip(string $text): string
    {
        return Str::limit($text, self::TEXT_LIMIT);
    }

    private function host(): string
    {
        return Str::limit((string) gethostname(), 110, '');
    }

    private function safely(Closure $write): void
    {
        try {
            $write();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
