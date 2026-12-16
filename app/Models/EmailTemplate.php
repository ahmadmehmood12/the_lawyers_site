<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Admin-edited email for a notification (key = notification event, e.g. appointment_booked), built in
 * Admin, Notifications, Email: subject, preheader, heading, rich body and layout options, with named
 * placeholders ({{client.name}} …). Only published, active rows are used; otherwise the built-in wording
 * is sent. Older rows with intro/outro text (and :name style placeholders) keep working.
 */
#[Fillable(['key', 'language', 'name', 'description', 'subject', 'preheader', 'heading', 'intro', 'outro', 'body', 'options', 'is_active', 'status', 'updated_by'])]
class EmailTemplate extends Model
{
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** The published, active template for an event in the recipient's language (English fallback). */
    public static function usable(string $key, string $language): ?self
    {
        return self::query()->where('key', $key)->whereIn('language', [$language, 'en'])->where('is_active', true)->where('status', 'published')
            ->orderByRaw('language = ? DESC', [$language])->first();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'options' => 'array'];
    }
}
