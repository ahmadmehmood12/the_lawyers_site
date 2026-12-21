<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * A `queue:work` process, seen through its heartbeat (written at most every 30 seconds while it runs).
 */
class QueueWorker extends Model
{
    use MassPrunable;

    /** A worker that has not reported for this long counts as offline. */
    public const ONLINE_WITHIN_SECONDS = 120;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'pid' => 'integer',
            'jobs_processed' => 'integer',
            'started_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'stopped_at' => 'datetime',
        ];
    }

    public function isOnline(): bool
    {
        return $this->stopped_at === null && $this->last_seen_at->gt(now()->subSeconds(self::ONLINE_WITHIN_SECONDS));
    }

    public function prunable(): Builder
    {
        return static::query()->where('last_seen_at', '<', now()->subDays(7));
    }
}
