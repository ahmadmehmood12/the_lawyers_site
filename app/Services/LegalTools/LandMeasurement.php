<?php

namespace App\Services\LegalTools;

/**
 * Land area units. Square yard, acre and hectare are fixed; the size of a Marla (and so a Kanal,
 * 20 Marla) depends on the local standard (e.g. 272.25 sq ft in revenue records, 225 sq ft in many
 * housing schemes), which comes from an admin-maintained land standard or the user.
 */
final class LandMeasurement
{
    public const SQFT_PER_SQYD = 9.0;

    public const SQFT_PER_ACRE = 43560.0;

    public const SQFT_PER_HECTARE = 107639.1041671;

    public const SQFT_PER_SQM = 10.7639104167;

    public const UNITS = ['marla', 'kanal', 'sqft', 'sqyd', 'sqm', 'acre', 'hectare'];

    public function __construct(public readonly float $marlaSqft = 272.25, public readonly int $kanalMarla = 20) {}

    public function toSqft(float $value, string $unit): float
    {
        return $value * $this->factor($unit);
    }

    public function fromSqft(float $sqft, string $unit): float
    {
        return $sqft / $this->factor($unit);
    }

    public function convert(float $value, string $from, string $to): float
    {
        return $this->fromSqft($this->toSqft($value, $from), $to);
    }

    public function factor(string $unit): float
    {
        return match ($unit) {
            'marla' => $this->marlaSqft,
            'kanal' => $this->marlaSqft * $this->kanalMarla,
            'sqyd' => self::SQFT_PER_SQYD,
            'sqm' => self::SQFT_PER_SQM,
            'acre' => self::SQFT_PER_ACRE,
            'hectare' => self::SQFT_PER_HECTARE,
            default => 1.0,
        };
    }

    public static function label(string $unit): string
    {
        return match ($unit) {
            'marla' => __('Marla'),
            'kanal' => __('Kanal'),
            'sqyd' => __('Square yards'),
            'sqm' => __('Square metres'),
            'acre' => __('Acres'),
            'hectare' => __('Hectares'),
            default => __('Square feet'),
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(bool $withMetric = true): array
    {
        return array_values(array_map(fn ($u) => ['value' => $u, 'label' => self::label($u)], array_filter(self::UNITS, fn ($u) => $withMetric || $u !== 'sqm')));
    }

    /** "1 Kanal 5 Marla 120 sq ft" style breakdown for local deeds. */
    public function kanalMarla(float $sqft): string
    {
        $kanalSqft = $this->marlaSqft * $this->kanalMarla;
        $kanal = (int) floor($sqft / $kanalSqft + 1e-9);
        $rest = $sqft - $kanal * $kanalSqft;
        $marla = (int) floor($rest / $this->marlaSqft + 1e-9);
        $feet = round($rest - $marla * $this->marlaSqft, 2);

        return trim(($kanal ? __(':n Kanal', ['n' => $kanal]).' ' : '').($marla ? __(':n Marla', ['n' => $marla]).' ' : '').($feet > 0.009 || (! $kanal && ! $marla) ? __(':n sq ft', ['n' => rtrim(rtrim(number_format($feet, 2, '.', ''), '0'), '.')]) : ''));
    }
}
