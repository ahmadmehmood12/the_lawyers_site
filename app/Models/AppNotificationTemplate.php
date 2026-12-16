<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Admin wording for an in-app (bell) or mobile push notification: title and body with named placeholders
 * ({{case.title}} …), per event key and language. Only published, active rows are used; otherwise the
 * built-in wording of the notification class is sent (docs/Features/Notification-Templates.md).
 */
#[Fillable(['channel', 'key', 'language', 'name', 'description', 'title', 'body', 'status', 'is_active', 'updated_by'])]
class AppNotificationTemplate extends Model
{
    public const Channels = ['in_app', 'push'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** The published, active template for an event in the recipient's language (English fallback). */
    public static function usable(string $channel, string $key, string $language): ?self
    {
        return self::query()->where('channel', $channel)->where('key', $key)->whereIn('language', [$language, 'en'])
            ->where('status', 'published')->where('is_active', true)->orderByRaw('language = ? DESC', [$language])->first();
    }
}
