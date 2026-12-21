<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * One attempt of a queued job by a worker, recorded by BackgroundWorkRecorder for Admin, Scheduler & Queue.
 * Holds the job's class name and timing only, never its payload (which can carry personal data).
 *
 * @property string $status processing|processed|failed|released
 */
class QueueJobRun extends Model
{
    use MassPrunable;

    public const RETENTION_DAYS = 14;

    public const STATUSES = ['processing', 'processed', 'failed', 'released'];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'duration_ms' => 'integer',
            'attempt' => 'integer',
        ];
    }

    public function prunable(): Builder
    {
        return static::query()->where('started_at', '<', now()->subDays(self::RETENTION_DAYS));
    }
}
