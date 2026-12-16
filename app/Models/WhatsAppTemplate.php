<?php

namespace App\Models;

use App\Support\Notifications\TemplateText;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['key', 'name', 'description', 'language', 'category', 'body_preview', 'variable_count', 'variable_map', 'header_type', 'status', 'is_active', 'updated_by'])]
#[Table('whatsapp_templates')]
class WhatsAppTemplate extends Model
{
    /** Meta only: the template was approved with a DOCUMENT header, so a PDF can travel with it. */
    public const HeaderDocument = 'document';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['variable_map' => 'array', 'is_active' => 'boolean'];
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** Whether the body uses named placeholders ({{client.name}}) rather than the old {{1}} form. */
    public function usesNamedPlaceholders(): bool
    {
        return TemplateText::hasNamed($this->body_preview);
    }

    /** The text to submit to Meta: named placeholders as {{1}}, {{2}} … in the order of variable_map. */
    public function metaBody(): string
    {
        return $this->usesNamedPlaceholders() ? TemplateText::numbered($this->body_preview, $this->variable_map ?? []) : (string) $this->body_preview;
    }

    public function hasDocumentHeader(): bool
    {
        return $this->header_type === self::HeaderDocument;
    }
}
