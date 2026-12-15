<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['key', 'name', 'language', 'category', 'body_preview', 'variable_count', 'header_type', 'status'])]
#[Table('whatsapp_templates')]
class WhatsAppTemplate extends Model
{
    /** Meta only: the template was approved with a DOCUMENT header, so a PDF can travel with it. */
    public const HeaderDocument = 'document';

    public function hasDocumentHeader(): bool
    {
        return $this->header_type === self::HeaderDocument;
    }
}
