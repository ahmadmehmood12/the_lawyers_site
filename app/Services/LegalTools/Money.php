<?php

namespace App\Services\LegalTools;

/** Rupee formatting for calculation steps and reports ("Rs 1,250,000", "Rs 12,345.50"). */
final class Money
{
    public static function format(float|int|null $amount): string
    {
        $amount = (float) ($amount ?? 0);
        $decimals = abs($amount - round($amount)) < 0.005 ? 0 : 2;

        return 'Rs '.number_format($amount, $decimals);
    }

    public static function round(float $amount): float
    {
        return round($amount, 2);
    }
}
