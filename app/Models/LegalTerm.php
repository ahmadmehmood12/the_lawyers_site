<?php

namespace App\Models;

use App\Models\Concerns\HasLegalWorkflow;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** A Pakistani legal dictionary entry in English and Urdu (docs/Modules/Legal-Tools.md#dictionary). */
#[Fillable(['slug', 'term', 'term_ur', 'category', 'summary', 'summary_ur', 'definition', 'definition_ur', 'provision', 'example', 'example_ur', 'related_terms', 'related_topics', 'source_reference', 'review_due_on', 'status', 'created_by', 'updated_by', 'reviewed_by', 'reviewed_at', 'published_by', 'published_at'])]
class LegalTerm extends Model
{
    use HasLegalWorkflow;

    public const CATEGORIES = ['family', 'civil', 'criminal', 'property', 'constitutional', 'evidence', 'general'];

    protected function casts(): array
    {
        return ['related_terms' => 'array', 'related_topics' => 'array'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public static function categoryLabel(string $category): string
    {
        return match ($category) {
            'family' => __('Family law'),
            'civil' => __('Civil law'),
            'criminal' => __('Criminal law'),
            'property' => __('Property law'),
            'constitutional' => __('Constitutional law'),
            'evidence' => __('Evidence'),
            default => __('General'),
        };
    }

    /** @return array<string, mixed> */
    public function toListItem(): array
    {
        return [
            'slug' => $this->slug,
            'term' => $this->term,
            'term_ur' => $this->term_ur,
            'category' => $this->category,
            'category_label' => self::categoryLabel($this->category),
            'summary' => $this->summary,
            'summary_ur' => $this->summary_ur,
        ];
    }
}
