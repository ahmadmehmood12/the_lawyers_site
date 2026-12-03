<?php

namespace App\Services\LegalTools;

/**
 * Evaluates the amount formula stored in a rule's config (court fees, transfer charges):
 *  - fixed:      {amount}
 *  - percentage: {rate} or per-status rates {filer_rate, non_filer_rate, late_filer_rate}
 *  - slabs:      [{from, to|null, base, rate, per, per_amount}] → base + rate% of the excess over
 *                `from` + per_amount for every `per` rupees (or part) of the excess
 *  - manual:     the amount must be worked out by hand (never guessed)
 * plus optional {min, max, rounding: none|nearest|ceil}. A formula with a missing number is
 * "incomplete" and returns no amount, so the calculator shows "manual verification required".
 */
class RuleFormula
{
    /**
     * @param  array<string, mixed>  $config
     * @param  array{status?: string}  $context
     * @return array{complete: bool, amount: ?float, formula: string, steps: list<string>, limit: ?string}
     */
    public function evaluate(array $config, float $value, array $context = []): array
    {
        $type = $config['type'] ?? 'manual';
        $steps = [];
        $amount = null;
        $formula = '';

        switch ($type) {
            case 'fixed':
                if (! is_numeric($config['amount'] ?? null)) {
                    return $this->incomplete(__('Fixed amount not set'));
                }
                $amount = (float) $config['amount'];
                $formula = __('Fixed amount: :amount', ['amount' => Money::format($amount)]);
                break;

            case 'percentage':
                $rate = $this->rate($config, $context['status'] ?? null);
                if ($rate === null) {
                    return $this->incomplete(__('Rate not set'));
                }
                $amount = $value * $rate / 100;
                $formula = __(':rate% of :value', ['rate' => $this->pct($rate), 'value' => Money::format($value)]);
                $steps[] = $formula.' = '.Money::format($amount);
                break;

            case 'slabs':
                $slab = $this->slabFor($config['slabs'] ?? [], $value);
                if ($slab === null) {
                    return $this->incomplete(__('No slab covers this value'));
                }
                $hasStep = is_numeric($slab['per'] ?? null) && is_numeric($slab['per_amount'] ?? null);
                if (! is_numeric($slab['base'] ?? null) && ! is_numeric($slab['rate'] ?? null) && ! $hasStep) {
                    return $this->incomplete(__('The slab for this value has no fee or rate set'));
                }
                $from = (float) ($slab['from'] ?? 0);
                $excess = max(0, $value - $from);
                $amount = (float) ($slab['base'] ?? 0);
                $parts = [Money::format($amount)];
                if (is_numeric($slab['rate'] ?? null) && (float) $slab['rate'] > 0) {
                    $add = $excess * (float) $slab['rate'] / 100;
                    $amount += $add;
                    $parts[] = __(':rate% of :excess', ['rate' => $this->pct((float) $slab['rate']), 'excess' => Money::format($excess)]);
                }
                if (is_numeric($slab['per'] ?? null) && (float) $slab['per'] > 0 && is_numeric($slab['per_amount'] ?? null)) {
                    $units = (int) ceil($excess / (float) $slab['per']);
                    $add = $units * (float) $slab['per_amount'];
                    $amount += $add;
                    $parts[] = __(':units × :amount for every :per or part beyond :from', ['units' => $units, 'amount' => Money::format((float) $slab['per_amount']), 'per' => Money::format((float) $slab['per']), 'from' => Money::format($from)]);
                }
                $range = $slab['to'] === null || $slab['to'] === '' ? __('above :from', ['from' => Money::format($from)]) : __(':from to :to', ['from' => Money::format($from), 'to' => Money::format((float) $slab['to'])]);
                $formula = __('Slab :range: :parts', ['range' => $range, 'parts' => implode(' + ', $parts)]);
                $steps[] = $formula.' = '.Money::format($amount);
                break;

            default:
                return $this->incomplete(__('This item must be worked out manually'));
        }

        $limit = null;
        if (is_numeric($config['min'] ?? null) && $amount < (float) $config['min']) {
            $amount = (float) $config['min'];
            $limit = __('Minimum applied: :amount', ['amount' => Money::format($amount)]);
        }
        if (is_numeric($config['max'] ?? null) && $amount > (float) $config['max']) {
            $amount = (float) $config['max'];
            $limit = __('Maximum (cap) applied: :amount', ['amount' => Money::format($amount)]);
        }
        $limit && $steps[] = $limit;

        $amount = match ($config['rounding'] ?? 'nearest') {
            'ceil' => ceil($amount),
            'none' => round($amount, 2),
            default => round($amount),
        };

        return ['complete' => true, 'amount' => $amount, 'formula' => $formula, 'steps' => $steps, 'limit' => $limit];
    }

    /** Rate for a filer / non-filer / late filer, falling back to the general rate. */
    private function rate(array $config, ?string $status): ?float
    {
        $byStatus = match ($status) {
            'filer' => $config['filer_rate'] ?? null,
            'non_filer' => $config['non_filer_rate'] ?? null,
            'late_filer' => $config['late_filer_rate'] ?? ($config['non_filer_rate'] ?? null),
            default => null,
        };

        $rate = is_numeric($byStatus) ? $byStatus : ($config['rate'] ?? null);

        return is_numeric($rate) ? (float) $rate : null;
    }

    /** @param  list<array<string, mixed>>  $slabs */
    private function slabFor(array $slabs, float $value): ?array
    {
        foreach ($slabs as $slab) {
            $from = (float) ($slab['from'] ?? 0);
            $to = $slab['to'] ?? null;
            $slab['to'] = is_numeric($to) ? (float) $to : null;
            if ($value >= $from && ($slab['to'] === null || $value <= $slab['to'])) {
                return $slab;
            }
        }

        return null;
    }

    private function pct(float $rate): string
    {
        return rtrim(rtrim(number_format($rate, 4, '.', ''), '0'), '.');
    }

    /** @return array{complete: bool, amount: null, formula: string, steps: list<string>, limit: null} */
    private function incomplete(string $why): array
    {
        return ['complete' => false, 'amount' => null, 'formula' => $why, 'steps' => [], 'limit' => null];
    }
}
