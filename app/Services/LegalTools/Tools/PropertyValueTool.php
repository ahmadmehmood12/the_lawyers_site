<?php

namespace App\Services\LegalTools\Tools;

use App\Services\LegalTools\LandMeasurement;
use App\Services\LegalTools\Money;
use App\Services\LegalTools\Tools\Concerns\UsesLandStandard;
use Carbon\Carbon;

/** Property value: area × market rate, purchase cost basis, appreciation and the area in every unit. */
class PropertyValueTool extends LegalTool
{
    use UsesLandStandard;

    public function key(): string
    {
        return 'property-value';
    }

    public function category(): string
    {
        return 'property';
    }

    public function name(): string
    {
        return __('Property value calculator');
    }

    public function description(): string
    {
        return __('Value a property from its size and the rate per Marla, Kanal, square foot, square yard or acre, with purchase cost and appreciation.');
    }

    public function icon(): string
    {
        return 'building-2';
    }

    public function fields(): array
    {
        $units = LandMeasurement::options(false);

        return [
            $this->field('number', 'area', __('Property size'), ['required' => true, 'min' => 0.0001, 'step' => 0.0001, 'section' => __('Property'), 'width' => 'half']),
            $this->field('select', 'unit', __('Size unit'), ['options' => $units, 'default' => 'marla', 'required' => true, 'section' => __('Property'), 'width' => 'half']),
            ...$this->standardFields(__('Property')),
            $this->field('money', 'rate', __('Current market rate'), ['required' => true, 'section' => __('Market value'), 'width' => 'half', 'hint' => __('Rate per unit chosen next, e.g. the going rate per Marla in the area.')]),
            $this->field('select', 'rate_unit', __('Rate is per'), ['options' => $units, 'default' => 'marla', 'required' => true, 'section' => __('Market value'), 'width' => 'half']),
            $this->field('money', 'purchase_value', __('Purchase price'), ['section' => __('Purchase'), 'width' => 'half']),
            $this->field('date', 'purchase_date', __('Purchase date'), ['section' => __('Purchase'), 'width' => 'half']),
            $this->field('repeater', 'costs', __('Additional costs'), ['section' => __('Purchase'), 'add_label' => __('Add cost'), 'item_label' => __('Cost'), 'max_items' => 15, 'hint' => __('Transfer taxes, registration, commission, construction or improvements.'), 'fields' => [
                $this->field('text', 'label', __('Description'), ['required' => true, 'max' => 120]),
                $this->field('money', 'amount', __('Amount'), ['required' => true]),
            ]]),
        ];
    }

    public function calculate(array $input): array
    {
        $result = $this->result();
        $m = $this->measurement($input, $result);
        $sqft = $m->toSqft($input['area'], $input['unit']);
        $ratePerSqft = $input['rate'] / $m->factor($input['rate_unit']);
        $market = Money::round($sqft * $ratePerSqft);
        $costs = array_sum(array_map(fn ($c) => (float) $c['amount'], $input['costs'] ?? []));
        $purchase = $input['purchase_value'] ?? null;

        $result->headline(__('Estimated market value'), $market, 'money', __(':area :unit at :rate per :rateUnit', ['area' => $this->num($input['area']), 'unit' => LandMeasurement::label($input['unit']), 'rate' => Money::format($input['rate']), 'rateUnit' => LandMeasurement::label($input['rate_unit'])]));
        $result->figure(__('Area'), round($sqft, 2), 'area');
        $result->figure(__('Rate per square foot'), round($ratePerSqft, 2), 'money');
        $result->step(__('Area in square feet'), __(':area :unit × :factor sq ft = :sqft sq ft', ['area' => $this->num($input['area']), 'unit' => LandMeasurement::label($input['unit']), 'factor' => $this->num($m->factor($input['unit'])), 'sqft' => $this->num($sqft)]));
        $result->step(__('Market value'), __(':sqft sq ft × :rate per sq ft = :value', ['sqft' => $this->num($sqft), 'rate' => Money::format($ratePerSqft), 'value' => Money::format($market)]));

        if ($purchase !== null || $costs > 0) {
            $basis = Money::round((float) $purchase + $costs);
            $gain = Money::round($market - $basis);
            $result->figure(__('Purchase price'), (float) $purchase, 'money');
            $costs > 0 && $result->figure(__('Additional costs'), Money::round($costs), 'money');
            $result->figure(__('Total cost'), $basis, 'money');
            $result->figure($gain >= 0 ? __('Appreciation') : __('Depreciation'), abs($gain), 'money', $gain >= 0 ? 'green' : 'red');
            if ($basis > 0) {
                $result->figure(__('Change in value'), round($gain / $basis * 100, 2), 'percent', $gain >= 0 ? 'green' : 'red');
                if (! empty($input['purchase_date'])) {
                    $years = Carbon::parse($input['purchase_date'])->diffInDays(today()) / 365.25;
                    if ($years >= 1 && $market > 0) {
                        $result->figure(__('Average yearly growth'), round((($market / $basis) ** (1 / $years) - 1) * 100, 2), 'percent');
                        $result->step(__('Average yearly growth'), __('Compound annual growth over :years years from the purchase date.', ['years' => number_format($years, 1)]));
                    }
                }
            }
            $result->step(__('Total cost'), __('Purchase price :p + additional costs :c = :t', ['p' => Money::format((float) $purchase), 'c' => Money::format($costs), 't' => Money::format($basis)]));
            if ($input['costs']) {
                $result->table(__('Additional costs'), [['key' => 'label', 'label' => __('Description')], ['key' => 'amount', 'label' => __('Amount'), 'format' => 'money', 'align' => 'end']], $input['costs'], ['label' => __('Total'), 'amount' => Money::round($costs)]);
            }
        }

        $result->table(__('Area in every unit'), [['key' => 'unit', 'label' => __('Unit')], ['key' => 'value', 'label' => __('Area'), 'format' => 'number', 'align' => 'end'], ['key' => 'value_at_rate', 'label' => __('Value'), 'format' => 'money', 'align' => 'end']],
            array_map(fn ($u) => ['unit' => LandMeasurement::label($u), 'value' => round($m->fromSqft($sqft, $u), 4), 'value_at_rate' => $market], LandMeasurement::UNITS));
        $result->note(__('In local terms: :breakdown.', ['breakdown' => $m->kanalMarla($sqft)]));
        $result->note(__('Market value is an estimate from the rate entered. Official valuation tables (District Collector / FBR rates) may differ and are used for taxes and stamp duty.'));

        return $result->toArray();
    }

    private function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 4), '0'), '.');
    }
}
