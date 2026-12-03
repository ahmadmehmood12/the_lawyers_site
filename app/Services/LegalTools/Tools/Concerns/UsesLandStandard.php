<?php

namespace App\Services\LegalTools\Tools\Concerns;

use App\Models\LegalRule;
use App\Services\LegalTools\LandMeasurement;
use App\Services\LegalTools\ResultBuilder;
use App\Services\LegalTools\RuleBook;

/**
 * Marla size picker shared by the property tools: a published land standard (admin, Legal Tools →
 * Rules → Land measurement standards) or a custom Marla size typed by the user. Nothing assumes one
 * universal Marla.
 */
trait UsesLandStandard
{
    /** @return list<array<string, mixed>> */
    protected function standardFields(string $section, ?array $visibleIf = null): array
    {
        $options = collect(app(RuleBook::class)->rules('land_standard'))->map(fn (LegalRule $r) => [
            'value' => (string) $r->id,
            'label' => ($r->localized('name') ?? $r->name).' — '.__('1 Marla = :sqft sq ft', ['sqft' => rtrim(rtrim(number_format((float) ($r->config['marla_sqft'] ?? 0), 2, '.', ''), '0'), '.')]),
        ])->push(['value' => 'custom', 'label' => __('Custom Marla size')])->values()->all();

        return [
            $this->field('select', 'standard', __('Marla standard'), ['options' => $options, 'default' => $options[0]['value'], 'required' => true, 'section' => $section, 'hint' => __('Marla size differs by area and scheme. Use the standard written in the title documents or the society’s bylaws.'), 'visible_if' => $visibleIf]),
            $this->field('number', 'marla_sqft', __('Square feet in one Marla'), ['min' => 100, 'max' => 500, 'step' => 0.01, 'default' => null, 'required' => true, 'section' => $section, 'suffix' => 'sq ft', 'visible_if' => ['field' => 'standard', 'equals' => 'custom'], 'width' => 'half']),
        ];
    }

    /** @param  array<string, mixed>  $input */
    protected function measurement(array $input, ?ResultBuilder $result = null): LandMeasurement
    {
        if (($input['standard'] ?? null) === 'custom') {
            $result?->note(__('Custom Marla size used: 1 Marla = :sqft sq ft, 1 Kanal = 20 Marla.', ['sqft' => $input['marla_sqft']]));

            return new LandMeasurement((float) $input['marla_sqft']);
        }
        $rule = app(RuleBook::class)->find('land_standard', $input['standard'] ?? null);
        if ($rule) {
            $result?->rule($rule->toCalculator());

            return new LandMeasurement((float) ($rule->config['marla_sqft'] ?? 272.25), (int) ($rule->config['kanal_marla'] ?? 20));
        }

        return new LandMeasurement((float) ($input['marla_sqft'] ?: 272.25));
    }
}
