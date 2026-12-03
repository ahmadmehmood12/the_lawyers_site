<?php

namespace App\Models\Concerns;

use App\Enums\LegalContentStatus;
use App\Models\LegalRevision;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Publishing workflow shared by Legal Tools content and calculator rules: status
 * (draft → under review → published → archived), who wrote / changed / reviewed / published it,
 * the revision history and the "review due" date that flags outdated legal content.
 * Transitions go through App\Services\LegalTools\ContentWorkflow.
 */
trait HasLegalWorkflow
{
    public function initializeHasLegalWorkflow(): void
    {
        $this->mergeCasts([
            'status' => LegalContentStatus::class,
            'reviewed_at' => 'datetime',
            'published_at' => 'datetime',
            'review_due_on' => 'date',
        ]);
    }

    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where($this->qualifyColumn('status'), LegalContentStatus::Published->value);
    }

    public function revisions(): MorphMany
    {
        return $this->morphMany(LegalRevision::class, 'revisable')->latest('id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    /** Review date has passed (or, for rules, the rule's effective period has ended). */
    public function isOutdated(): bool
    {
        if ($this->review_due_on !== null && $this->review_due_on->isPast()) {
            return true;
        }

        return isset($this->attributes['effective_to']) && $this->effective_to !== null && $this->effective_to->lt(today());
    }

    /** Text in the current locale; Urdu falls back to English when not written yet. */
    public function localized(string $field): ?string
    {
        if (app()->getLocale() === 'ur') {
            $urdu = $this->getAttribute($field.'_ur');
            if (is_string($urdu) && trim($urdu) !== '') {
                return $urdu;
            }
        }

        return $this->getAttribute($field);
    }

    /**
     * Workflow facts for admin tables and the "last reviewed" line on public pages.
     *
     * @return array{status: string, status_label: string, outdated: bool, review_due_on: ?string, updated_at: ?string, updated_by: ?string, reviewed_at: ?string, reviewed_by: ?string, published_at: ?string, published_by: ?string}
     */
    public function workflowSummary(): array
    {
        return [
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'outdated' => $this->isOutdated(),
            'review_due_on' => $this->review_due_on?->toDateString(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'updated_by' => $this->editor?->name,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'reviewed_by' => $this->reviewer?->name,
            'published_at' => $this->published_at?->toIso8601String(),
            'published_by' => $this->publisher?->name,
        ];
    }
}
