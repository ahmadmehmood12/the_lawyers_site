<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Publishing workflow for Legal Tools content and calculator rules (docs/Modules/Legal-Tools.md):
 * draft → under review (a legal professional checks it) → published → archived.
 * Only published content is shown to lawyers or used by a calculator.
 */
enum LegalContentStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case UnderReview = 'under_review';
    case Published = 'published';
    case Archived = 'archived';

    public static function translationGroup(): string
    {
        return 'legal_content_status';
    }
}
