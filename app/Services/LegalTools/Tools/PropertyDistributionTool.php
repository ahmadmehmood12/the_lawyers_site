<?php

namespace App\Services\LegalTools\Tools;

use App\Services\LegalTools\LandMeasurement;
use App\Services\LegalTools\Money;
use App\Services\LegalTools\Tools\Concerns\UsesLandStandard;
use Illuminate\Validation\Validator;

/** Splits a property's value and/or area between co-owners by equal shares or percentages. */
class PropertyDistributionTool extends LegalTool
{
    use UsesLandStandard;

    public function key(): string
    {
        return 'property-distribution';
    }

    public function category(): string
    {
        return 'property';
    }

    public function name(): string
    {
        return __('Property distribution calculator');
    }

    public function description(): string
    {
        return __('Work out each co-owner’s share of a property in rupees and in land area, by equal shares or ownership percentages.');
    }

    public function icon(): string
    {
        return 'split';
    }

    public function fields(): array
    {
        return [
            $this->field('money', 'total_value', __('Total property value'), ['section' => __('Property'), 'width' => 'half', 'hint' => __('Leave empty to split the area only.')]),
            $this->field('number', 'total_area', __('Total area'), ['min' => 0, 'step' => 0.0001, 'section' => __('Property'), 'width' => 'half', 'hint' => __('Leave empty to split the value only.')]),
            $this->field('select', 'unit', __('Area unit'), ['options' => LandMeasurement::options(false), 'default' => 'marla', 'section' => __('Property'), 'width' => 'half']),
            ...$this->standardFields(__('Property')),
            $this->field('segmented', 'split', __('How is it owned?'), ['options' => $this->options(['equal' => __('Equal shares'), 'percent' => __('By percentage')]), 'default' => 'equal', 'required' => true, 'section' => __('Owners')]),
            $this->field('repeater', 'owners', __('Owners'), ['section' => __('Owners'), 'required' => true, 'min_items' => 1, 'max_items' => 50, 'add_label' => __('Add owner'), 'item_label' => __('Owner'), 'default' => [['name' => '', 'percent' => null], ['name' => '', 'percent' => null]], 'fields' => [
                $this->field('text', 'name', __('Owner name'), ['max' => 120, 'personal' => true]),
                $this->field('percent', 'percent', __('Share %'), ['min' => 0, 'max' => 100, 'step' => 0.0001]),
            ]]),
        ];
    }

    protected function after(Validator $validator, array $input): void
    {
        $value = (float) ($input['total_value'] ?? 0);
        $area = (float) ($input['total_area'] ?? 0);
        if ($value <= 0 && $area <= 0) {
            $this->fail($validator, 'total_value', __('Enter the total value, the total area, or both.'));
        }
        if (($input['split'] ?? 'equal') === 'percent') {
            $sum = array_sum(array_map(fn ($o) => (float) ($o['percent'] ?? 0), $input['owners'] ?? []));
            if (abs($sum - 100) > 0.01) {
                $this->fail($validator, 'owners', __('Ownership percentages add up to :sum%. They must add up to 100%.', ['sum' => round($sum, 4)]));
            }
        }
    }

    public function calculate(array $input): array
    {
        $result = $this->result();
        $owners = $input['owners'];
        $count = count($owners);
        $value = (float) ($input['total_value'] ?? 0);
        $area = (float) ($input['total_area'] ?? 0);
        $m = $area > 0 ? $this->measurement($input, $result) : null;
        $sqft = $m ? $m->toSqft($area, $input['unit']) : 0;
        $equal = $input['split'] === 'equal';

        $rows = [];
        $allocated = 0.0;
        foreach ($owners as $i => $owner) {
            $pct = $equal ? 100 / $count : (float) $owner['percent'];
            $amount = Money::round($value * $pct / 100);
            if ($i === $count - 1) {
                $amount = Money::round($value - $allocated);
            }
            $allocated += $amount;
            $rows[] = [
                'owner' => $owner['name'] ?: __('Owner :n', ['n' => $i + 1]),
                'percent' => round($pct, 4),
                'value' => $value > 0 ? $amount : null,
                'area' => $area > 0 ? round($area * $pct / 100, 4) : null,
                'sqft' => $area > 0 ? round($sqft * $pct / 100, 2) : null,
                'local' => $area > 0 ? $m->kanalMarla($sqft * $pct / 100) : null,
            ];
        }

        $value > 0 && $result->headline(__('Total value distributed'), $value, 'money', __(':n owners', ['n' => $count]));
        $value <= 0 && $result->headline(__('Total area distributed'), round($sqft, 2), 'area', __(':n owners', ['n' => $count]));
        $columns = [['key' => 'owner', 'label' => __('Owner')], ['key' => 'percent', 'label' => __('Share'), 'format' => 'percent', 'align' => 'end']];
        $value > 0 && $columns[] = ['key' => 'value', 'label' => __('Value'), 'format' => 'money', 'align' => 'end'];
        if ($area > 0) {
            $columns[] = ['key' => 'area', 'label' => LandMeasurement::label($input['unit']), 'format' => 'number', 'align' => 'end'];
            $columns[] = ['key' => 'sqft', 'label' => __('Square feet'), 'format' => 'number', 'align' => 'end'];
            $columns[] = ['key' => 'local', 'label' => __('Kanal / Marla')];
        }
        $result->table(__('Each owner’s share'), $columns, $rows, array_filter(['owner' => __('Total'), 'percent' => 100, 'value' => $value > 0 ? $value : null, 'area' => $area > 0 ? $area : null, 'sqft' => $area > 0 ? round($sqft, 2) : null]));
        $result->chart(__('Ownership'), array_map(fn ($r) => ['label' => $r['owner'], 'value' => $r['value'] ?? $r['percent']], $rows), 'donut', $value > 0 ? 'money' : 'percent');
        $result->step(__('Method'), $equal ? __('Equal shares: 100% ÷ :n owners = :p% each.', ['n' => $count, 'p' => round(100 / $count, 4)]) : __('Each owner’s percentage applied to the total.'));
        $value > 0 && $result->note(__('Rounding differences (paisa) are adjusted on the last owner so the shares add up to the total exactly.'));
        $result->note(__('This splits ownership arithmetically. A physical partition (taqseem) of land follows the revenue or civil court procedure and may not give each owner an identical piece.'));

        return $result->toArray();
    }
}
