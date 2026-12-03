<?php

namespace App\Services\LegalTools\Tools;

use App\Models\LegalRule;
use App\Services\LegalTools\CourtCalendar;
use App\Services\LegalTools\RuleBook;
use Carbon\Carbon;

/** Indicative expiry of a statutory or contractual notice period (published notice rules or custom). */
class NoticeDeadlineTool extends LegalTool
{
    public function key(): string
    {
        return 'notice-deadline';
    }

    public function category(): string
    {
        return 'court';
    }

    public function name(): string
    {
        return __('Legal notice deadline calculator');
    }

    public function description(): string
    {
        return __('Work out when a statutory or contractual notice period expires and the earliest date to act on it.');
    }

    public function icon(): string
    {
        return 'mail-warning';
    }

    public function fields(): array
    {
        $rules = collect(app(RuleBook::class)->rules('notice_period'))->map(fn (LegalRule $r) => [
            'value' => (string) $r->id,
            'label' => ($r->localized('name') ?? $r->name).' — '.CourtCalendar::periodLabel((int) ($r->config['period'] ?? 0), $r->config['unit'] ?? 'days'),
        ])->push(['value' => 'custom', 'label' => __('Contractual / other period')])->values()->all();

        return [
            $this->field('select', 'rule_id', __('Notice type'), ['options' => $rules, 'default' => $rules[0]['value'], 'required' => true, 'section' => __('Notice')]),
            $this->field('integer', 'custom_period', __('Notice period'), ['min' => 1, 'max' => 3650, 'required' => true, 'section' => __('Notice'), 'width' => 'half', 'visible_if' => ['field' => 'rule_id', 'equals' => 'custom']]),
            $this->field('select', 'custom_unit', __('Unit'), ['options' => $this->options(['days' => __('Days'), 'months' => __('Months')]), 'default' => 'days', 'required' => true, 'section' => __('Notice'), 'width' => 'half', 'visible_if' => ['field' => 'rule_id', 'equals' => 'custom']]),
            $this->field('text', 'custom_basis', __('Basis'), ['max' => 160, 'section' => __('Notice'), 'visible_if' => ['field' => 'rule_id', 'equals' => 'custom'], 'placeholder' => __('e.g. clause 14 of the agreement')]),
            $this->field('date', 'notice_date', __('Notice served / received on'), ['required' => true, 'section' => __('Dates'), 'width' => 'half']),
            $this->field('toggle', 'exclude_first_day', __('Exclude the day of service'), ['default' => true, 'section' => __('Dates'), 'width' => 'half', 'always_show' => true, 'hint' => __('General Clauses Act, 1897, s. 9: the first day of a period is excluded.')]),
        ];
    }

    public function calculate(array $input): array
    {
        $result = $this->result();
        $served = Carbon::parse($input['notice_date']);
        $rule = $input['rule_id'] === 'custom' ? null : app(RuleBook::class)->find('notice_period', $input['rule_id']);
        $period = $rule ? (int) ($rule->config['period'] ?? 0) : (int) $input['custom_period'];
        $unit = $rule ? ($rule->config['unit'] ?? 'days') : $input['custom_unit'];
        $from = $input['exclude_first_day'] ? $served : $served->copy()->subDay();
        $expiry = CourtCalendar::addPeriod($from, $period, $unit);
        $actFrom = $expiry->copy()->addDay();
        $remaining = (int) today()->diffInDays($expiry, false);

        $result->headline(__('Notice period expires'), $expiry->toDateString(), 'date', $expiry->translatedFormat('l'));
        $result->figure(__('Earliest date to act'), $actFrom->toDateString(), 'date');
        $result->figure(__('Notice period'), CourtCalendar::periodLabel($period, $unit), 'text');
        $result->figure($remaining >= 0 ? __('Days remaining') : __('Days since expiry'), abs($remaining), 'days', $remaining >= 0 ? 'gold' : 'green');
        $result->step(__('Calculation'), __(':period from :date (:first).', ['period' => CourtCalendar::periodLabel($period, $unit), 'date' => $served->toDateString(), 'first' => $input['exclude_first_day'] ? __('day of service excluded') : __('day of service counted')]));
        $result->step(__('Expiry'), $expiry->toDateString());

        if ($rule) {
            $result->rule($rule->toCalculator());
            ! empty($rule->config['basis']) && $result->explain(__('About this notice'), (string) $rule->config['basis']);
        } else {
            $input['custom_basis'] && $result->note(__('Basis: :b', ['b' => $input['custom_basis']]));
        }
        $result->note(__('Proof of the date of service (courier receipt, acknowledgment due card) decides when the period starts.'));
        $result->warn(__('Indicative only. The statute, the contract and the mode of service decide how the period is counted; some notices must expire with the end of a month or year of a tenancy.'), 'info');

        return $result->toArray();
    }
}
