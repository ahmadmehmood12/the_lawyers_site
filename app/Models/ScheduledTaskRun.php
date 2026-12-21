<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * One run of a task from routes/console.php, recorded by BackgroundWorkRecorder for Admin, Scheduler & Queue.
 *
 * @property string $task artisan command line without the php/artisan prefix, e.g. "reminders:dispatch --slot=evening"
 * @property string $status running|success|failed|skipped
 */
class ScheduledTaskRun extends Model
{
    use MassPrunable;

    public const RETENTION_DAYS = 90;

    public const STATUSES = ['running', 'success', 'failed', 'skipped'];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'duration_ms' => 'integer',
            'exit_code' => 'integer',
        ];
    }

    public function prunable(): Builder
    {
        return static::query()->where('started_at', '<', now()->subDays(self::RETENTION_DAYS));
    }
}
