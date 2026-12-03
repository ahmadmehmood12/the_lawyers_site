<?php

namespace App\Models;

use App\Models\Concerns\HasLegalWorkflow;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A Pakistani statute in the legal reference library (federal or provincial). */
#[Fillable(['slug', 'title', 'title_ur', 'short_title', 'year', 'jurisdiction', 'category', 'description', 'description_ur', 'source_url', 'source_reference', 'sort_order', 'review_due_on', 'status', 'created_by', 'updated_by', 'reviewed_by', 'reviewed_at', 'published_by', 'published_at'])]
class LegalAct extends Model
{
    use HasLegalWorkflow;

    public const CATEGORIES = ['constitutional', 'criminal', 'civil', 'family', 'property', 'evidence', 'revenue', 'procedure'];

    protected function casts(): array
    {
        return ['year' => 'integer', 'sort_order' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function sections(): HasMany
    {
        return $this->hasMany(LegalSection::class)->orderBy('sort_key')->orderBy('id');
    }

    public static function categoryLabel(string $category): string
    {
        return match ($category) {
            'constitutional' => __('Constitutional'),
            'criminal' => __('Criminal law'),
            'civil' => __('Civil procedure'),
            'family' => __('Family law'),
            'property' => __('Property law'),
            'evidence' => __('Evidence'),
            'revenue' => __('Land revenue'),
            default => __('Procedure and fees'),
        };
    }

    /** @return array<string, mixed> */
    public function toListItem(): array
    {
        return [
            'slug' => $this->slug,
            'title' => $this->localized('title'),
            'title_en' => $this->title,
            'short_title' => $this->short_title,
            'year' => $this->year,
            'jurisdiction' => $this->jurisdiction,
            'jurisdiction_label' => LegalRule::jurisdictionLabel($this->jurisdiction),
            'category' => $this->category,
            'category_label' => self::categoryLabel($this->category),
            'description' => $this->localized('description'),
        ];
    }
}
