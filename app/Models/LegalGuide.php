<?php

namespace App\Models;

use App\Models\Concerns\HasLegalWorkflow;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A practice guide (e.g. Haq Mehr, Talaq, Khula, Dissolution of marriage): sections with English and
 * Urdu text, FAQs and statutory references. Plain text with paragraphs, no HTML.
 */
#[Fillable(['slug', 'category', 'title', 'title_ur', 'summary', 'summary_ur', 'sections', 'faqs', 'references', 'jurisdiction', 'icon', 'sort_order', 'source_reference', 'review_due_on', 'status', 'created_by', 'updated_by', 'reviewed_by', 'reviewed_at', 'published_by', 'published_at'])]
class LegalGuide extends Model
{
    use HasLegalWorkflow;

    public const CATEGORIES = ['family', 'property', 'civil', 'criminal', 'procedure'];

    protected function casts(): array
    {
        return ['sections' => 'array', 'faqs' => 'array', 'references' => 'array', 'sort_order' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
