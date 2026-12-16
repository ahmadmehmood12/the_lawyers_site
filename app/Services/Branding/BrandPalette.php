<?php

namespace App\Services\Branding;

use App\Models\Setting;

/**
 * The one brand palette of the platform (docs/Features/Branding.md), set in Admin, Settings, Branding.
 *
 * Admins pick a preset (navy-gold, white-green) and may override its primary and accent colour.
 * Everything else is derived here, once, and consumed by every surface:
 *  - website: cssVariables() overrides the Tailwind tokens --color-navy-* and --color-gold-* on <html>,
 *    so every utility class (bg-navy-900, text-gold-600 …) follows without per-component colours;
 *  - email and PDF: email() gives concrete hex values for inline styles (no CSS variables there);
 *  - mobile app: toArray() travels in the public app config.
 *
 * Scales are generated in OKLCH: the picked colour keeps its exact value at the step whose lightness
 * is closest, and the other steps follow the lightness and chroma curve of the default scale.
 */
class BrandPalette
{
    /** @var array<string, array{label: string, primary: string, accent: string, ivory: string, paper: string}> */
    public const Presets = [
        'navy-gold' => ['label' => 'Navy & gold', 'primary' => '#0f1e36', 'accent' => '#b8892b', 'ivory' => '#faf8f3', 'paper' => '#f4f1e9'],
        'white-green' => ['label' => 'White & green', 'primary' => '#0f2c1e', 'accent' => '#b8892b', 'ivory' => '#ffffff', 'paper' => '#f6f7f4'],
    ];

    public const PrimarySteps = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];

    public const AccentSteps = [50, 100, 200, 300, 400, 500, 600, 700];

    /** Hand-tuned scales for the preset colours (identical to resources/css/app.css). */
    private const PresetPrimaryScales = [
        '#0f1e36' => ['#f2f5fa', '#e1e8f2', '#c3d0e3', '#97abc9', '#6580a9', '#45628d', '#344c72', '#283c5c', '#1b2b45', '#0f1e36', '#091325'],
        '#0f2c1e' => ['#f4f7f5', '#e3ebe6', '#c8d6cd', '#9db3a5', '#6c8977', '#4a6a56', '#345442', '#264333', '#193426', '#0f2c1e', '#081a11'],
    ];

    private const PresetAccentScales = [
        '#b8892b' => ['#fbf7ec', '#f4eacb', '#e9d596', '#dcbb5f', '#cfa33b', '#b8892b', '#966a22', '#774f1f'],
    ];

    /** @var array<string, self> Built palettes keyed by their settings, so queue workers pick up new colours. */
    private static array $built = [];

    public function __construct(public readonly string $preset, public readonly string $primary, public readonly string $accent) {}

    /** The published palette (settings are cached; scales are built once per distinct setting). */
    public static function current(): self
    {
        $signature = implode('|', [Setting::get('site_theme'), Setting::get('brand_primary'), Setting::get('brand_accent')]);

        return self::$built[$signature] ??= self::make(Setting::get('site_theme'), Setting::get('brand_primary'), Setting::get('brand_accent'));
    }

    public static function make(?string $preset, ?string $primary = null, ?string $accent = null): self
    {
        $preset = self::presetKey($preset);

        return new self(
            $preset,
            self::normalise($primary) ?? self::Presets[$preset]['primary'],
            self::normalise($accent) ?? self::Presets[$preset]['accent'],
        );
    }

    public static function presetKey(?string $preset): string
    {
        return array_key_exists((string) $preset, self::Presets) ? (string) $preset : 'navy-gold';
    }

    /** "#ABC" / "abcdef" → "#aabbcc"; anything else → null. */
    public static function normalise(?string $hex): ?string
    {
        $hex = strtolower(ltrim(trim((string) $hex), '#'));

        if (preg_match('/^[0-9a-f]{3}$/', $hex)) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        return preg_match('/^[0-9a-f]{6}$/', $hex) ? '#'.$hex : null;
    }

    /** Whether the colours differ from the preset's own. */
    public function isCustom(): bool
    {
        return $this->primary !== self::Presets[$this->preset]['primary'] || $this->accent !== self::Presets[$this->preset]['accent'];
    }

    /** @return array<int, string> step => hex (50 … 950) */
    public function primaryScale(): array
    {
        return self::scale($this->primary, self::PrimarySteps, self::PresetPrimaryScales);
    }

    /** @return array<int, string> step => hex (50 … 700) */
    public function accentScale(): array
    {
        return self::scale($this->accent, self::AccentSteps, self::PresetAccentScales);
    }

    /** @return array{ivory: string, paper: string} */
    public function surfaces(): array
    {
        return ['ivory' => self::Presets[$this->preset]['ivory'], 'paper' => self::Presets[$this->preset]['paper']];
    }

    /**
     * CSS custom properties that drive every brand-coloured utility on the website.
     *
     * @return array<string, string>
     */
    public function cssVariables(): array
    {
        $vars = [];

        foreach ($this->primaryScale() as $step => $hex) {
            $vars['--color-navy-'.$step] = $hex;
        }

        foreach ($this->accentScale() as $step => $hex) {
            $vars['--color-gold-'.$step] = $hex;
        }

        return [...$vars, '--color-ivory' => $this->surfaces()['ivory'], '--color-paper' => $this->surfaces()['paper']];
    }

    /** Inline style for the <html> element. */
    public function inlineStyle(): string
    {
        return collect($this->cssVariables())->map(fn (string $value, string $name) => $name.':'.$value)->implode(';');
    }

    /**
     * Concrete colours for inline styles in emails and PDFs (email clients and mPDF have no CSS variables).
     *
     * @return array<string, string>
     */
    public function email(): array
    {
        $p = $this->primaryScale();
        $a = $this->accentScale();

        return [
            'ink' => $p[900], 'ink_soft' => $p[700], 'muted' => $p[500], 'faint' => $p[400],
            'rule' => $p[100], 'rule_strong' => $p[200], 'panel' => $p[50],
            'header' => $p[900], 'header_text' => '#ffffff', 'button' => $p[900], 'button_text' => '#ffffff',
            'accent' => $a[500], 'accent_light' => $a[200], 'accent_strong' => $a[600], 'accent_ink' => $a[700], 'accent_soft' => $a[50], 'accent_rule' => $a[100],
            'surface' => $this->surfaces()['paper'], 'ivory' => $this->surfaces()['ivory'], 'card' => '#ffffff',
            'success' => '#1b754b',
        ];
    }

    /**
     * For the mobile app and the admin preview.
     *
     * @return array{preset: string, primary: string, accent: string, custom: bool, primary_scale: array<int, string>, accent_scale: array<int, string>, surfaces: array{ivory: string, paper: string}}
     */
    public function toArray(): array
    {
        return [
            'preset' => $this->preset,
            'primary' => $this->primary,
            'accent' => $this->accent,
            'custom' => $this->isCustom(),
            'primary_scale' => $this->primaryScale(),
            'accent_scale' => $this->accentScale(),
            'surfaces' => $this->surfaces(),
        ];
    }

    /**
     * @param  list<int>  $steps
     * @param  array<string, list<string>>  $presets
     * @return array<int, string>
     */
    private static function scale(string $anchor, array $steps, array $presets): array
    {
        if (isset($presets[$anchor])) {
            return array_combine($steps, $presets[$anchor]);
        }

        // Lightness and relative chroma of each step, read from the first preset scale.
        $reference = array_map(self::toOklch(...), array_values($presets)[0]);
        $peak = max(array_column($reference, 1)) ?: 1;
        [$lightness, $chroma, $hue] = self::toOklch($anchor);

        $anchorIndex = 0;
        foreach ($reference as $i => $ref) {
            if (abs($ref[0] - $lightness) < abs($reference[$anchorIndex][0] - $lightness)) {
                $anchorIndex = $i;
            }
        }

        $anchorShape = max($reference[$anchorIndex][1] / $peak, 0.05);
        $scale = [];

        foreach ($steps as $i => $step) {
            $scale[$step] = $i === $anchorIndex
                ? $anchor
                : self::fromOklch($reference[$i][0], $chroma * (($reference[$i][1] / $peak) / $anchorShape), $hue);
        }

        return $scale;
    }

    /** @return array{0: float, 1: float, 2: float} lightness, chroma, hue (degrees) */
    private static function toOklch(string $hex): array
    {
        [$r, $g, $b] = array_map(fn (string $c) => self::toLinear(hexdec($c) / 255), str_split(ltrim($hex, '#'), 2));

        $l = pow(0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b, 1 / 3);
        $m = pow(0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b, 1 / 3);
        $s = pow(0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b, 1 / 3);

        $lightness = 0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s;
        $a = 1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s;
        $bb = 0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s;

        return [$lightness, sqrt($a * $a + $bb * $bb), rad2deg(atan2($bb, $a))];
    }

    /** OKLCH → sRGB hex, lowering chroma until the colour fits the sRGB gamut. */
    private static function fromOklch(float $lightness, float $chroma, float $hue): string
    {
        for ($i = 0; $i < 40; $i++) {
            $rgb = self::oklabToLinear($lightness, $chroma * cos(deg2rad($hue)), $chroma * sin(deg2rad($hue)));

            if (min($rgb) >= -0.0005 && max($rgb) <= 1.0005) {
                break;
            }

            $chroma *= 0.92;
        }

        return '#'.implode('', array_map(fn (float $c) => str_pad(dechex((int) round(max(0, min(1, self::fromLinear($c))) * 255)), 2, '0', STR_PAD_LEFT), $rgb));
    }

    /** @return array{0: float, 1: float, 2: float} */
    private static function oklabToLinear(float $lightness, float $a, float $b): array
    {
        $l = ($lightness + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
        $m = ($lightness - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
        $s = ($lightness - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;

        return [
            4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
            -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
            -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
        ];
    }

    private static function toLinear(float $c): float
    {
        return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    }

    private static function fromLinear(float $c): float
    {
        return $c <= 0.0031308 ? 12.92 * $c : 1.055 * (max($c, 0) ** (1 / 2.4)) - 0.055;
    }
}
