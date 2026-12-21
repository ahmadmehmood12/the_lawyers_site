<?php

namespace App\Support\Notifications;

use App\Models\Setting;
use App\Support\PublicFile;

/**
 * Layout options of the email template builder (Admin, Notifications, Email) and the helpers the branded
 * layout (resources/views/mail/notification.blade.php) uses to turn the editor's HTML into email-safe markup.
 */
class EmailLayout
{
    /** @var array<string, mixed> Used when a template has no options (and for the built-in wording). */
    public const Defaults = [
        'logo' => 'site',           // site | name | custom | none
        'logo_path' => null,        // custom logo (public disk)
        'logo_url' => null,
        'header_style' => 'brand',  // brand (primary background) | light (white)
        'header_align' => 'start',  // start | center
        'show_details' => true,     // the facts table the notification fills in (case, date, court …)
        'show_button' => true,
        'button_label' => null,
        'show_signature' => true,
        'footer_text' => null,
        'show_contact' => false,
        'show_social' => false,
        'show_reason' => true,      // "You receive this because …"
    ];

    /**
     * Options saved with a template, merged over the defaults; the custom logo path becomes a URL.
     *
     * @param  array<string, mixed>|null  $options
     * @return array<string, mixed>
     */
    public static function options(?array $options): array
    {
        $merged = array_merge(self::Defaults, array_intersect_key($options ?? [], self::Defaults));
        $merged['logo_url'] = $merged['logo'] === 'custom' ? PublicFile::url($merged['logo_path']) : null;

        return $merged;
    }

    /**
     * View data every branded email needs besides its content.
     *
     * @return array{logo: string|null, contact: array<string, string|null>, social: array<string, string|null>}
     */
    public static function shared(): array
    {
        return [
            'logo' => PublicFile::url(Setting::get('site_logo_path')),
            'contact' => ['email' => Setting::get('contact_email'), 'phone' => Setting::get('contact_phone'), 'address' => Setting::get('contact_address')],
            'social' => collect(['facebook', 'instagram', 'youtube', 'linkedin', 'x', 'threads', 'whatsapp'])->mapWithKeys(fn ($n) => [$n => Setting::get('social_'.$n)])->all(),
        ];
    }

    /**
     * Adds inline styles to the editor's HTML (email clients ignore <style> blocks), in brand colours.
     *
     * @param  array<string, string>  $brand
     */
    public static function inlineStyles(string $html, array $brand): string
    {
        $styles = [
            'p' => 'margin:0 0 12px;font-size:15px;line-height:1.6;color:'.$brand['ink_soft'],
            'h2' => 'margin:20px 0 10px;font-size:18px;line-height:1.35;font-weight:700;color:'.$brand['ink'],
            'h3' => 'margin:16px 0 8px;font-size:16px;line-height:1.4;font-weight:700;color:'.$brand['ink'],
            'ul' => 'margin:0 0 12px;padding-inline-start:22px;',
            'ol' => 'margin:0 0 12px;padding-inline-start:22px;',
            'li' => 'margin:0 0 6px;font-size:15px;line-height:1.6;color:'.$brand['ink_soft'],
            'a' => 'color:'.$brand['ink'].';text-decoration:underline;font-weight:600',
            'blockquote' => 'margin:0 0 12px;padding:10px 14px;border-inline-start:3px solid '.$brand['accent'].';background:'.$brand['ivory'],
            'table' => 'width:100%;border-collapse:collapse;margin:0 0 12px;',
            'th' => 'padding:8px 10px;border:1px solid '.$brand['rule'].';background:'.$brand['panel'].';font-size:13px;text-align:start;color:'.$brand['ink'],
            'td' => 'padding:8px 10px;border:1px solid '.$brand['rule'].';font-size:14px;color:'.$brand['ink_soft'],
            'hr' => 'border:0;border-top:1px solid '.$brand['rule'].';margin:16px 0',
        ];

        return (string) preg_replace_callback('/<(p|h2|h3|ul|ol|li|a|blockquote|table|th|td|hr)(\s[^>]*)?>/i', function (array $m) use ($styles): string {
            $attributes = $m[2] ?? '';

            return str_contains(strtolower($attributes), 'style=')
                ? $m[0]
                : '<'.$m[1].$attributes.' style="'.$styles[strtolower($m[1])].'">';
        }, $html);
    }

    /** Plain-text version of the editor's HTML (for the text part of the email). */
    public static function plainText(string $html): string
    {
        $text = preg_replace(['/<\s*br\s*\/?>/i', '/<\/(p|h2|h3|li|blockquote|tr)>/i', '/<li[^>]*>/i'], ["\n", "\n\n", '- '], $html);

        return trim((string) preg_replace("/\n{3,}/", "\n\n", html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
