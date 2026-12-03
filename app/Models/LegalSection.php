<?php

namespace App\Models;

use App\Models\Concerns\HasLegalWorkflow;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One section / article / order-rule of a statute with an English and Urdu explanation, related
 * sections and case law. Case law entries carry `verified` so unverified citations are never shown.
 */
#[Fillable(['legal_act_id', 'number', 'sort_key', 'heading', 'heading_ur', 'explanation', 'explanation_ur', 'related_sections', 'case_law', 'keywords', 'source_reference', 'review_due_on', 'status', 'created_by', 'updated_by', 'reviewed_by', 'reviewed_at', 'published_by', 'published_at'])]
class LegalSection extends Model
{
    use HasLegalWorkflow;

    protected function casts(): array
    {
        return ['related_sections' => 'array', 'case_law' => 'array', 'sort_key' => 'integer'];
    }

    public function act(): BelongsTo
    {
        return $this->belongsTo(LegalAct::class, 'legal_act_id');
    }

    /** Numeric part of a section number ("497", "O.39 R.1" → 39001, "10-A" → 10) for ordering. */
    public static function sortKeyFor(string $number): int
    {
        if (preg_match('/O\.?\s*(\d+)\D+(\d+)/i', $number, $m)) {
            return 100000 + ((int) $m[1] * 1000) + (int) $m[2];
        }

        return preg_match('/(\d+)/', $number, $m) ? ((int) $m[1] * 10) + (preg_match('/\d+\s*-?\s*[A-Z]/i', $number) ? 1 : 0) : 0;
    }

    /** @return array<string, mixed> */
    public function toListItem(): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'heading' => $this->localized('heading'),
            'heading_en' => $this->heading,
            'excerpt' => str($this->localized('explanation'))->limit(180)->toString(),
            'act' => $this->relationLoaded('act') && $this->act ? ['slug' => $this->act->slug, 'title' => $this->act->localized('title'), 'short_title' => $this->act->short_title, 'year' => $this->act->year] : null,
        ];
    }
}
