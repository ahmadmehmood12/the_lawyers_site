<?php

namespace App\Services\LegalTools\Tools;

use App\Models\LegalRule;
use App\Services\LegalTools\LandMeasurement;
use App\Services\LegalTools\RuleBook;
use App\Services\LegalTools\Tools\Concerns\UsesLandStandard;

/** Land area converter between Marla, Kanal, square feet / yards / metres, acres and hectares. */
class LandConverterTool extends LegalTool
{
    use UsesLandStandard;

    public function key(): string
    {
        return 'land-converter';
    }

    public function category(): string
    {
        return 'property';
    }

    public function name(): string
    {
        return __('Land area converter');
    }

    public function description(): string
    {
        return __('Convert between Marla, Kanal, square feet, square yards, acres and hectares using the Marla standard that applies to the land.');
    }

    public function icon(): string
    {
        return 'ruler';
    }

    public function about(): array
    {
        return [
            __('1 Kanal = 20 Marla everywhere; the size of a Marla is what differs.'),
            __('Revenue records in Punjab generally use 1 Marla = 272.25 sq ft (30.25 sq yd), so 1 acre = 8 Kanal = 160 Marla. Many housing schemes use 225 sq ft.'),
            __('1 square yard = 9 sq ft, 1 acre = 43,560 sq ft, 1 hectare = 10,000 square metres (about 2.471 acres).'),
        ];
    }

    public function fields(): array
    {
        return [
            $this->field('number', 'value', __('Area'), ['required' => true, 'min' => 0.0001, 'step' => 0.0001, 'width' => 'half', 'section' => __('Convert')]),
            $this->field('select', 'unit', __('From unit'), ['options' => LandMeasurement::options(), 'default' => 'kanal', 'required' => true, 'width' => 'half', 'section' => __('Convert')]),
            ...$this->standardFields(__('Convert')),
        ];
    }

    public function calculate(array $input): array
    {
        $result = $this->result();
        $m = $this->measurement($input, $result);
        $sqft = $m->toSqft($input['value'], $input['unit']);
        $result->headline(LandMeasurement::label($input['unit']).': '.rtrim(rtrim(number_format($input['value'], 4), '0'), '.'), round($sqft, 2), 'area', $m->kanalMarla($sqft));

        $rows = array_map(fn ($u) => ['unit' => LandMeasurement::label($u), 'value' => round($m->fromSqft($sqft, $u), 6), 'factor' => round($m->factor($u), 4)], LandMeasurement::UNITS);
        $result->table(__('Converted area'), [['key' => 'unit', 'label' => __('Unit')], ['key' => 'value', 'label' => __('Area'), 'format' => 'number', 'align' => 'end'], ['key' => 'factor', 'label' => __('Square feet per unit'), 'format' => 'number', 'align' => 'end']], $rows);
        $result->step(__('Square feet'), __(':value × :factor = :sqft sq ft', ['value' => $input['value'], 'factor' => round($m->factor($input['unit']), 4), 'sqft' => round($sqft, 4)]));

        if (in_array($input['unit'], ['marla', 'kanal'], true)) {
            $standards = app(RuleBook::class)->rules('land_standard');
            if ($standards->count() > 1) {
                $result->table(__('The same :unit under each standard', ['unit' => LandMeasurement::label($input['unit'])]),
                    [['key' => 'standard', 'label' => __('Standard')], ['key' => 'sqft', 'label' => __('Square feet'), 'format' => 'number', 'align' => 'end'], ['key' => 'sqyd', 'label' => __('Square yards'), 'format' => 'number', 'align' => 'end']],
                    $standards->map(function (LegalRule $r) use ($input) {
                        $alt = new LandMeasurement((float) ($r->config['marla_sqft'] ?? 272.25), (int) ($r->config['kanal_marla'] ?? 20));
                        $s = $alt->toSqft($input['value'], $input['unit']);

                        return ['standard' => $r->localized('name') ?? $r->name, 'sqft' => round($s, 2), 'sqyd' => round($s / 9, 2)];
                    })->values()->all());
                $result->note(__('The same number of Marla can be a different area under different standards. Check which one the documents use.'));
            }
        }

        return $result->toArray();
    }
}
