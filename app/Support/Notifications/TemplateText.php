<?php

namespace App\Support\Notifications;

use App\Support\HtmlSanitizer;

/**
 * Fills named placeholders ({{client.name}}) in template text and converts WhatsApp bodies between the named
 * form admins edit and the numbered form ({{1}}, {{2}} …) that Meta approves and expects values for.
 */
class TemplateText
{
    public const Pattern = '/\{\{\s*([a-z_]+\.[a-z_]+)\s*\}\}/';

    /**
     * Placeholder keys in order of first appearance.
     *
     * @return list<string>
     */
    public static function keys(?string $text): array
    {
        preg_match_all(self::Pattern, (string) $text, $matches);

        return array_values(array_unique($matches[1]));
    }

    public static function hasNamed(?string $text): bool
    {
        return (bool) preg_match(self::Pattern, (string) $text);
    }

    /**
     * Plain text: every placeholder replaced by its value (unknown ones become empty).
     *
     * @param  array<string, string>  $values
     */
    public static function render(?string $text, array $values): string
    {
        return (string) preg_replace_callback(self::Pattern, fn (array $m) => $values[$m[1]] ?? '', (string) $text);
    }

    /**
     * Editor HTML: sanitised first, then placeholder chips (<span class="placeholder">{{key}}</span>) and bare
     * placeholders replaced by escaped values.
     *
     * @param  array<string, string>  $values
     */
    public static function renderHtml(?string $html, array $values): string
    {
        $clean = HtmlSanitizer::clean($html);
        $clean = (string) preg_replace_callback('/<span class="placeholder"[^>]*>\s*\{\{\s*([a-z_]+\.[a-z_]+)\s*\}\}\s*<\/span>/', fn (array $m) => e($values[$m[1]] ?? ''), $clean);

        return (string) preg_replace_callback(self::Pattern, fn (array $m) => e($values[$m[1]] ?? ''), $clean);
    }

    /**
     * The numbered text Meta approves: each key becomes {{position}} using $map (position = index + 1).
     *
     * @param  list<string>  $map
     */
    public static function numbered(string $text, array $map): string
    {
        return (string) preg_replace_callback(self::Pattern, function (array $m) use ($map) {
            $index = array_search($m[1], $map, true);

            return $index === false ? '' : '{{'.($index + 1).'}}';
        }, $text);
    }

    /**
     * Values in Meta's order for a variable map.
     *
     * @param  list<string>  $map
     * @param  array<string, string>  $values
     * @return list<string>
     */
    public static function orderedValues(array $map, array $values): array
    {
        return array_map(fn (string $key) => $values[$key] ?? '', $map);
    }

    /**
     * Keeps Meta's numbering stable: when the body still uses the same set of placeholders the existing map is
     * kept (so an approved template keeps matching), otherwise the order of first appearance is used.
     *
     * @param  list<string>|null  $existing
     * @return list<string>
     */
    public static function variableMap(string $body, ?array $existing): array
    {
        $keys = self::keys($body);
        $current = array_values($existing ?? []);

        return $current !== [] && count($current) === count($keys) && array_diff($keys, $current) === [] ? $current : $keys;
    }

    /**
     * Converts an old numbered body ({{1}} …) to named placeholders with the event's known order.
     *
     * @param  list<string>  $order  key for {{1}}, {{2}} …
     */
    public static function fromNumbered(string $body, array $order): string
    {
        return (string) preg_replace_callback('/\{\{\s*(\d+)\s*\}\}/', fn (array $m) => isset($order[(int) $m[1] - 1]) ? '{{'.$order[(int) $m[1] - 1].'}}' : $m[0], $body);
    }
}
