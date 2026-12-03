<?php

namespace App\Services\LegalTools\Tools;

use App\Services\LegalTools\Money;

/**
 * Maintenance (nafaqah) estimation worksheet. Pakistani law has no statutory maintenance formula;
 * the Family Court fixes an amount from the needs of the wife / children and the means and status
 * of the person liable. This worksheet only organises the figures for a proposal.
 */
class MaintenanceTool extends LegalTool
{
    public function key(): string
    {
        return 'maintenance-worksheet';
    }

    public function category(): string
    {
        return 'family';
    }

    public function name(): string
    {
        return __('Maintenance estimation worksheet');
    }

    public function description(): string
    {
        return __('Organise children’s monthly needs and the payer’s income into a proposed maintenance figure for negotiation or a Family Court claim.');
    }

    public function icon(): string
    {
        return 'hand-coins';
    }

    public function guide(): ?string
    {
        return 'maintenance-nafaqah';
    }

    public function about(): array
    {
        return [
            __('There is no universal statutory maintenance formula in Pakistan. The Family Court decides on the needs of the claimant and the means and status of the person liable.'),
            __('A father is bound to maintain his minor children; a husband to maintain his wife during the marriage and her iddat (Muslim personal law; s. 9 MFLO; Family Courts Act, 1964).'),
            __('The Family Court may fix interim maintenance at the start of the case (s. 17A, Family Courts Act, 1964) and can provide for an annual increase.'),
        ];
    }

    public function disclaimer(): string
    {
        return __('Estimation worksheet only — not a judicial determination. Pakistani law does not set one maintenance formula; the Family Court fixes maintenance on the facts, the needs of the claimant and the means of the person liable.');
    }

    public function fields(): array
    {
        return [
            $this->field('money', 'monthly_income', __('Payer’s monthly income'), ['required' => true, 'section' => __('Income and household'), 'width' => 'half', 'hint' => __('Net monthly income from all sources.')]),
            $this->field('money', 'household_expenses', __('Monthly household expenses'), ['section' => __('Income and household'), 'width' => 'half', 'hint' => __('Rent, utilities, food and transport for the household the children live in.')]),
            $this->field('integer', 'household_members', __('People in that household'), ['min' => 1, 'max' => 30, 'default' => 2, 'section' => __('Income and household'), 'width' => 'half', 'hint' => __('Including the children.')]),
            $this->field('percent', 'annual_increase', __('Annual increase to propose'), ['min' => 0, 'max' => 50, 'step' => 0.5, 'section' => __('Income and household'), 'width' => 'half', 'hint' => __('Optional. The court may fix a yearly increase.')]),
            $this->field('repeater', 'children', __('Children'), ['section' => __('Children'), 'required' => true, 'min_items' => 1, 'max_items' => 15, 'add_label' => __('Add child'), 'item_label' => __('Child'), 'default' => [['name' => '', 'age' => null, 'education' => null, 'medical' => null, 'other' => null]], 'fields' => [
                $this->field('text', 'name', __('Name'), ['max' => 80, 'personal' => true]),
                $this->field('integer', 'age', __('Age (years)'), ['required' => true, 'min' => 0, 'max' => 25]),
                $this->field('money', 'education', __('Education per month')),
                $this->field('money', 'medical', __('Medical per month')),
                $this->field('money', 'other', __('Clothing and other per month')),
            ]]),
        ];
    }

    public function calculate(array $input): array
    {
        $result = $this->result();
        $children = $input['children'];
        $members = max(1, (int) ($input['household_members'] ?? 1));
        $household = (float) ($input['household_expenses'] ?? 0);
        $perHead = $household / $members;
        $income = (float) $input['monthly_income'];

        $rows = [];
        $total = 0.0;
        foreach ($children as $i => $child) {
            $direct = (float) $child['education'] + (float) $child['medical'] + (float) $child['other'];
            $monthly = Money::round($direct + $perHead);
            $total += $monthly;
            $rows[] = [
                'child' => $child['name'] ?: __('Child :n', ['n' => $i + 1]),
                'age' => $child['age'],
                'household' => Money::round($perHead),
                'education' => (float) $child['education'],
                'medical' => (float) $child['medical'],
                'other' => (float) $child['other'],
                'monthly' => $monthly,
            ];
            if ((int) $child['age'] >= 18) {
                $result->note(__(':child is :age. Maintenance of a major child depends on the facts (e.g. a daughter until marriage, or a disabled child); have it checked.', ['child' => $rows[$i]['child'], 'age' => $child['age']]));
            }
        }
        $total = Money::round($total);
        $share = $income > 0 ? round($total / $income * 100, 2) : null;

        $result->headline(__('Proposed monthly maintenance'), $total, 'money', __('for :n child(ren)', ['n' => count($children)]));
        $result->figure(__('Payer’s monthly income'), $income);
        $result->figure(__('Household cost per person'), Money::round($perHead));
        $share !== null && $result->figure(__('Share of payer’s income'), $share, 'percent', $share > 50 ? 'red' : null);
        $result->figure(__('Yearly total'), Money::round($total * 12));

        $result->table(__('Monthly needs per child'), [
            ['key' => 'child', 'label' => __('Child')], ['key' => 'age', 'label' => __('Age'), 'format' => 'number', 'align' => 'end'],
            ['key' => 'household', 'label' => __('Household share'), 'format' => 'money', 'align' => 'end'], ['key' => 'education', 'label' => __('Education'), 'format' => 'money', 'align' => 'end'],
            ['key' => 'medical', 'label' => __('Medical'), 'format' => 'money', 'align' => 'end'], ['key' => 'other', 'label' => __('Other'), 'format' => 'money', 'align' => 'end'],
            ['key' => 'monthly', 'label' => __('Monthly'), 'format' => 'money', 'align' => 'end'],
        ], $rows, ['child' => __('Total'), 'monthly' => $total]);
        $result->chart(__('Monthly needs'), array_map(fn ($r) => ['label' => $r['child'], 'value' => $r['monthly']], $rows), 'bars');

        $result->step(__('Household share'), __('Household expenses :h ÷ :m people = :p per person, added for each child.', ['h' => Money::format($household), 'm' => $members, 'p' => Money::format($perHead)]));
        $result->step(__('Each child'), __('Household share + education + medical + other expenses.'));

        if (($input['annual_increase'] ?? 0) > 0) {
            $r = (float) $input['annual_increase'];
            $years = [];
            for ($y = 1; $y <= 5; $y++) {
                $years[] = ['year' => __('Year :n', ['n' => $y]), 'monthly' => Money::round($total * ((1 + $r / 100) ** ($y - 1)))];
            }
            $result->table(__('With :r% yearly increase', ['r' => $r]), [['key' => 'year', 'label' => __('Year')], ['key' => 'monthly', 'label' => __('Monthly'), 'format' => 'money', 'align' => 'end']], $years);
        }
        if ($share !== null && $share > 50) {
            $result->warn(__('The proposal is more than half the payer’s income. Courts weigh the payer’s means and other dependants; expect the figure to be tested.'));
        }
        $result->warn(__('Pakistani law does not establish one universal statutory maintenance formula. This is an estimation worksheet, not a judicial determination.'), 'info');
        $result->reference(__('Muslim Family Laws Ordinance, 1961, s. 9'), __('Maintenance: application to the Chairman, Union Council'));
        $result->reference(__('Family Courts Act, 1964, s. 5 and Schedule; s. 17A'), __('Suits for maintenance; interim maintenance'));
        $result->reference(__('Code of Criminal Procedure, 1898, s. 488'), __('Maintenance of wives and children (magisterial remedy)'));

        return $result->toArray();
    }
}
