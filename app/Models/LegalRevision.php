<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** History entry for a legal rule or content item: who did what, the changed fields and a note. */
#[Fillable(['revisable_type', 'revisable_id', 'action', 'status_from', 'status_to', 'changes', 'note', 'user_id', 'created_at'])]
class LegalRevision extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['changes' => 'array', 'created_at' => 'datetime'];
    }

    public function revisable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, mixed> */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action,
            'status_from' => $this->status_from,
            'status_to' => $this->status_to,
            'fields' => array_keys($this->changes ?? []),
            'changes' => $this->changes ?? [],
            'note' => $this->note,
            'user' => $this->user?->name,
            'at' => $this->created_at?->toIso8601String(),
        ];
    }
}
