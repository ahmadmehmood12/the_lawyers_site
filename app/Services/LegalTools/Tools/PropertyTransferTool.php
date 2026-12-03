<?php

namespace App\Services\LegalTools\Tools;

use App\Models\LegalRule;
use App\Services\LegalTools\Money;
use App\Services\LegalTools\RuleBook;
use App\Services\LegalTools\RuleFormula;
use Carbon\Carbon;

/**
 * Property transfer cost estimator. Every charge (stamp duty, registration fee, CVT, withholding
 * taxes, local government fees …) is a published `property_transfer` rule for the province (plus
 * federal rules), with filer / non-filer rates, applicability and an effective date. No rate is in
 * code; with no published rule the tool says manual verification is required.
 */
class PropertyTransferTool extends LegalTool
{
    public const PROPERTY_TYPES = ['residential', 'commercial', 'agricultural', 'plot', 'industrial'];

    public const AREA_TYPES = ['urban', 'rural', 'cantonment', 'housing_scheme'];

    public function key(): string
    {
        return 'property-transfer';
    }

    public function category(): string
    {
        return 'property';
    }

    public function name(): string
    {
        return __('Property transfer cost estimator');
    }

    public function description(): string
    {
        return __('Estimate stamp duty, registration fee, CVT, withholding taxes and other charges on a property transfer, from the rates published for each province.');
    }

    public function icon(): string
    {
        return 'landmark';
    }

    public function about(): array
    {
        return [
            __('Rates come from the Legal Tools rule book, each with its province, legal provision and effective date. They change with Finance Acts and notifications.'),
            __('Taxes are usually charged on the higher of the declared price and the official valuation (District Collector / FBR rates).'),
        ];
    }

    public function fields(): array
    {
        $statuses = $this->options(['filer' => __('Filer (active taxpayer)'), 'non_filer' => __('Non-filer'), 'late_filer' => __('Late filer')]);

        return [
            $this->field('select', 'jurisdiction', __('Province / territory'), ['options' => LegalRule::jurisdictionOptions(false), 'default' => 'punjab', 'required' => true, 'section' => __('Property'), 'width' => 'half']),
            $this->field('text', 'location', __('City / area'), ['max' => 120, 'section' => __('Property'), 'width' => 'half', 'placeholder' => __('e.g. Lahore, DHA Phase 6')]),
            $this->field('select', 'area_type', __('Area type'), ['options' => $this->options(['urban' => __('Urban'), 'rural' => __('Rural'), 'cantonment' => __('Cantonment'), 'housing_scheme' => __('Housing scheme / society')]), 'default' => 'urban', 'required' => true, 'section' => __('Property'), 'width' => 'half']),
            $this->field('select', 'property_type', __('Property type'), ['options' => $this->options(['residential' => __('Residential (built)'), 'plot' => __('Plot (open land)'), 'commercial' => __('Commercial'), 'agricultural' => __('Agricultural land'), 'industrial' => __('Industrial')]), 'default' => 'residential', 'required' => true, 'section' => __('Property'), 'width' => 'half']),
            $this->field('money', 'property_value', __('Sale price (declared value)'), ['required' => true, 'min' => 1, 'section' => __('Value'), 'width' => 'half']),
            $this->field('money', 'official_value', __('Official valuation (DC / FBR)'), ['section' => __('Value'), 'width' => 'half', 'hint' => __('Optional. Charges based on the higher value use it when it is higher.')]),
            $this->field('select', 'buyer_status', __('Buyer’s tax status'), ['options' => $statuses, 'default' => 'filer', 'required' => true, 'section' => __('Parties'), 'width' => 'half']),
            $this->field('select', 'seller_status', __('Seller’s tax status'), ['options' => $statuses, 'default' => 'filer', 'required' => true, 'section' => __('Parties'), 'width' => 'half']),
            $this->field('date', 'transfer_date', __('Transfer date'), ['section' => __('Parties'), 'width' => 'half', 'hint' => __('Rates in force on this day are used (default today).')]),
            $this->field('repeater', 'other_charges', __('Other charges'), ['section' => __('Other charges'), 'add_label' => __('Add charge'), 'item_label' => __('Charge'), 'max_items' => 15, 'hint' => __('Society transfer fee, NOC fee, commission or any other cost you want in the total.'), 'fields' => [
                $this->field('text', 'label', __('Description'), ['required' => true, 'max' => 120]),
                $this->field('money', 'amount', __('Amount'), ['required' => true]),
                $this->field('select', 'payer', __('Paid by'), ['options' => $this->options(['buyer' => __('Buyer'), 'seller' => __('Seller')]), 'default' => 'buyer', 'required' => true]),
            ]]),
        ];
    }

    public function calculate(array $input): array
    {
        $result = $this->result();
        $on = ! empty($input['transfer_date']) ? Carbon::parse($input['transfer_date']) : today();
        $declared = (float) $input['property_value'];
        $official = (float) ($input['official_value'] ?? 0);
        $formula = app(RuleFormula::class);

        $rules = app(RuleBook::class)->rules('property_transfer', $input['jurisdiction'], $on)->filter(function (LegalRule $rule) use ($input) {
            $types = $rule->config['property_types'] ?? [];
            $areas = $rule->config['area_types'] ?? [];

            return (! $types || in_array($input['property_type'], $types, true)) && (! $areas || in_array($input['area_type'], $areas, true));
        });

        $rows = [];
        $totals = ['buyer' => 0.0, 'seller' => 0.0];
        $incomplete = 0;
        foreach ($rules as $rule) {
            $basis = $rule->config['value_basis'] ?? 'higher';
            $value = match ($basis) {
                'declared' => $declared,
                'official' => $official > 0 ? $official : $declared,
                default => max($declared, $official),
            };
            $payer = $rule->config['payer'] ?? 'buyer';
            $status = $payer === 'seller' ? $input['seller_status'] : $input['buyer_status'];
            $eval = $formula->evaluate($rule->config, $value, ['status' => $status]);
            $result->rule($rule->toCalculator());
            if (! $eval['complete']) {
                $incomplete++;
            } else {
                $totals[$payer === 'seller' ? 'seller' : 'buyer'] += $eval['amount'];
            }
            $rows[] = [
                'charge' => $rule->localized('name') ?? $rule->name,
                'payer' => $payer === 'seller' ? __('Seller') : __('Buyer'),
                'basis' => $eval['complete'] ? $eval['formula'] : __('Manual verification required: :why', ['why' => $eval['formula']]),
                'amount' => $eval['amount'],
                'provision' => $rule->legal_provision,
                'effective' => $rule->effective_from?->toDateString(),
            ];
            foreach ($eval['steps'] as $step) {
                $result->step($rule->localized('name') ?? $rule->name, $step);
            }
        }

        foreach ($input['other_charges'] ?? [] as $charge) {
            $totals[$charge['payer'] === 'seller' ? 'seller' : 'buyer'] += (float) $charge['amount'];
            $rows[] = ['charge' => $charge['label'], 'payer' => $charge['payer'] === 'seller' ? __('Seller') : __('Buyer'), 'basis' => __('Entered by you'), 'amount' => (float) $charge['amount'], 'provision' => null, 'effective' => null];
        }

        $total = Money::round($totals['buyer'] + $totals['seller']);
        $result->headline(__('Estimated transfer costs'), $total, 'money', __(':province, value used :value', ['province' => LegalRule::jurisdictionLabel($input['jurisdiction']), 'value' => Money::format(max($declared, $official))]));
        $result->figure(__('Paid by the buyer'), Money::round($totals['buyer']));
        $result->figure(__('Paid by the seller'), Money::round($totals['seller']));
        $result->figure(__('Buyer’s total outlay (price + buyer charges)'), Money::round($declared + $totals['buyer']));
        $declared > 0 && $result->figure(__('Charges as % of the price'), round($total / $declared * 100, 2), 'percent');

        if ($rows) {
            $result->table(__('Breakdown'), [
                ['key' => 'charge', 'label' => __('Charge')], ['key' => 'payer', 'label' => __('Paid by')], ['key' => 'basis', 'label' => __('Basis')],
                ['key' => 'amount', 'label' => __('Amount'), 'format' => 'money', 'align' => 'end'], ['key' => 'provision', 'label' => __('Provision')], ['key' => 'effective', 'label' => __('In force from'), 'format' => 'date'],
            ], $rows, ['charge' => __('Total'), 'amount' => $total]);
            $result->chart(__('Charges'), array_map(fn ($r) => ['label' => $r['charge'], 'value' => (float) $r['amount']], $rows), 'bars');
        }

        if ($rules->isEmpty()) {
            $result->status('no_rule')->warn(__('No published transfer charges are on file for :province on this date. Government charges must be verified manually from the current Finance Act and notifications; only the charges you entered are totalled.', ['province' => LegalRule::jurisdictionLabel($input['jurisdiction'])]), 'danger');
        } elseif ($incomplete > 0) {
            $result->status('no_rule')->warn(__(':n charge(s) could not be calculated and need manual verification. The total leaves them out.', ['n' => $incomplete]), 'danger');
        }
        $result->warn(__('Estimate only, not an official government calculation. Rates depend on the property’s location, valuation tables, tax status and the latest Finance Act; confirm with the registration office or a tax adviser.'), 'info');
        $result->reference(__('Stamp Act, 1899'), __('Conveyance duty, as amended by each province'));
        $result->reference(__('Registration Act, 1908'), __('Registration of sale deeds (s. 17) and fees'));
        $result->reference(__('Income Tax Ordinance, 2001'), __('Advance tax on sale (s. 236C) and purchase (s. 236K) of immovable property'));

        return $result->toArray();
    }
}
