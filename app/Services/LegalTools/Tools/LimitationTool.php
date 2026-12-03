<?php

namespace App\Services\LegalTools\Tools;

use App\Models\LegalRule;
use App\Services\LegalTools\CourtCalendar;
use App\Services\LegalTools\RuleBook;
use Carbon\Carbon;
use Illuminate\Validation\Validator;

/**
 * Indicative limitation deadline. Periods come from published `limitation` rules (article / section,
 * period, when time starts, whether s. 5 condonation is available) or a custom period. Applies the
 * exclusion of the first day (s. 12(1)), time for certified copies (s. 12(2)–(3)), other excluded
 * time (ss. 13–15) and court-closed days (s. 4). Never assumes one period for every case.
 */
class LimitationTool extends LegalTool
{
    public function key(): string
    {
        return 'limitation';
    }

    public function category(): string
    {
        return 'court';
    }

    public function name(): string
    {
        return __('Limitation period calculator');
    }

    public function description(): string
    {
        return __('Indicative last date for a suit, appeal or application from the applicable article of the Limitation Act, 1908, with exclusions and court holidays.');
    }

    public function icon(): string
    {
        return 'hourglass';
    }

    public function about(): array
    {
        return [
            __('Every suit, appeal and application has its own period in the First Schedule of the Limitation Act, 1908 or in the special law that governs it. Special laws prevail.'),
            __('A suit, appeal or application made after the period must be dismissed even if limitation is not raised (s. 3), subject to the exceptions in the Act.'),
        ];
    }

    public function fields(): array
    {
        $rules = collect(app(RuleBook::class)->rules('limitation'))->map(fn (LegalRule $r) => [
            'value' => (string) $r->id,
            'label' => ($r->localized('name') ?? $r->name).' — '.CourtCalendar::periodLabel((int) ($r->config['period'] ?? 0), $r->config['unit'] ?? 'days'),
            'meta' => ['jurisdiction' => $r->jurisdiction, 'category' => $r->category],
        ])->push(['value' => 'custom', 'label' => __('Other / custom period'), 'meta' => []])->values()->all();

        return [
            $this->field('select', 'rule_id', __('Suit, appeal or application'), ['options' => $rules, 'default' => $rules[0]['value'], 'required' => true, 'section' => __('Matter')]),
            $this->field('integer', 'custom_period', __('Period'), ['min' => 1, 'max' => 10000, 'required' => true, 'section' => __('Matter'), 'width' => 'half', 'visible_if' => ['field' => 'rule_id', 'equals' => 'custom']]),
            $this->field('select', 'custom_unit', __('Unit'), ['options' => $this->options(['days' => __('Days'), 'months' => __('Months'), 'years' => __('Years')]), 'default' => 'days', 'required' => true, 'section' => __('Matter'), 'width' => 'half', 'visible_if' => ['field' => 'rule_id', 'equals' => 'custom']]),
            $this->field('text', 'custom_provision', __('Provision'), ['max' => 160, 'section' => __('Matter'), 'visible_if' => ['field' => 'rule_id', 'equals' => 'custom'], 'placeholder' => __('e.g. s. 30, Punjab Pre-emption Act, 1991')]),
            $this->field('date', 'start_date', __('Date time starts to run'), ['required' => true, 'section' => __('Dates'), 'width' => 'half', 'hint' => __('Cause of action, decree, order or other event in the third column of the article.')]),
            $this->field('select', 'jurisdiction', __('Province / territory (court holidays)'), ['options' => LegalRule::jurisdictionOptions(false), 'default' => 'punjab', 'required' => true, 'section' => __('Dates'), 'width' => 'half']),
            $this->field('date', 'copy_applied_on', __('Certified copy applied for on'), ['section' => __('Excluded time'), 'width' => 'half', 'hint' => __('Appeals, revisions and reviews: time to obtain copies is excluded (s. 12).')]),
            $this->field('date', 'copy_ready_on', __('Certified copy ready on'), ['section' => __('Excluded time'), 'width' => 'half']),
            $this->field('integer', 'excluded_days', __('Other excluded days'), ['min' => 0, 'max' => 20000, 'default' => 0, 'section' => __('Excluded time'), 'width' => 'half', 'hint' => __('e.g. time in a court without jurisdiction (s. 14) or under a stay (s. 15).')]),
            $this->field('toggle', 'saturday_closed', __('Courts are closed on Saturdays'), ['section' => __('Excluded time'), 'width' => 'half']),
        ];
    }

    protected function after(Validator $validator, array $input): void
    {
        if (! empty($input['copy_applied_on']) && ! empty($input['copy_ready_on']) && strtotime((string) $input['copy_ready_on']) < strtotime((string) $input['copy_applied_on'])) {
            $this->fail($validator, 'copy_ready_on', __('The copy cannot be ready before it was applied for.'));
        }
        if (($input['rule_id'] ?? null) !== 'custom' && ! app(RuleBook::class)->find('limitation', $input['rule_id'] ?? null)) {
            $this->fail($validator, 'rule_id', __('Choose a limitation article or a custom period.'));
        }
    }

    public function calculate(array $input): array
    {
        $result = $this->result();
        $start = Carbon::parse($input['start_date']);
        $rule = $input['rule_id'] === 'custom' ? null : app(RuleBook::class)->find('limitation', $input['rule_id']);
        $period = $rule ? (int) ($rule->config['period'] ?? 0) : (int) $input['custom_period'];
        $unit = $rule ? ($rule->config['unit'] ?? 'days') : $input['custom_unit'];
        $name = $rule ? ($rule->localized('name') ?? $rule->name) : ($input['custom_provision'] ?: __('Custom period'));

        $expiry = CourtCalendar::addPeriod($start, $period, $unit);
        $result->step(__('Period'), __(':name: :period from :start (the first day is excluded, s. 12(1)).', ['name' => $name, 'period' => CourtCalendar::periodLabel($period, $unit), 'start' => $start->toDateString()]));
        $result->step(__('Period ends'), $expiry->toDateString());

        $copyDays = 0;
        if (! empty($input['copy_applied_on']) && ! empty($input['copy_ready_on'])) {
            $copyDays = (int) Carbon::parse($input['copy_applied_on'])->diffInDays(Carbon::parse($input['copy_ready_on'])) + 1;
            $result->step(__('Time for certified copy (s. 12)'), __(':n days excluded (:from to :to, both days counted).', ['n' => $copyDays, 'from' => $input['copy_applied_on'], 'to' => $input['copy_ready_on']]));
        }
        $other = (int) ($input['excluded_days'] ?? 0);
        $other > 0 && $result->step(__('Other excluded time'), __(':n days', ['n' => $other]));
        $last = $expiry->copy()->addDays($copyDays + $other);
        ($copyDays + $other) > 0 && $result->step(__('After exclusions'), $last->toDateString());

        $open = app(CourtCalendar::class)->nextOpenDay($last, $input['jurisdiction'], (bool) $input['saturday_closed']);
        if ($open['moved']) {
            $result->step(__('Court closed (s. 4)'), __('The last day falls when the court is closed (:days); the filing can be made on the day it reopens.', ['days' => implode('; ', $open['reasons'])]));
        }
        $deadline = $open['date'];
        $remaining = (int) today()->diffInDays($deadline, false);

        $result->headline(__('Indicative last date'), $deadline->toDateString(), 'date', $deadline->translatedFormat('l'));
        $result->figure(__('Limitation period'), CourtCalendar::periodLabel($period, $unit), 'text');
        $result->figure(__('Time started'), $start->toDateString(), 'date');
        $result->figure($remaining >= 0 ? __('Days remaining') : __('Days overdue'), abs($remaining), 'days', $remaining < 0 ? 'red' : ($remaining <= 15 ? 'gold' : 'green'));
        $remaining < 0 && $result->status('manual_review')->warn(__('On this calculation the period has expired. Check the starting point and exclusions; for appeals and applications consider condonation of delay under s. 5 with sufficient cause.'), 'danger');

        if ($rule) {
            $result->rule($rule->toCalculator());
            ! empty($rule->config['starts_from']) && $result->explain(__('Time begins to run'), (string) (app()->getLocale() === 'ur' && ! empty($rule->config['starts_from_ur']) ? $rule->config['starts_from_ur'] : $rule->config['starts_from']));
        }
        if ($rule && ($rule->config['condonable'] ?? false)) {
            $result->explain(__('Extension (s. 5)'), __('An appeal or application may be admitted after the period if the court is satisfied there was sufficient cause for the delay; each day of delay must usually be explained.'));
        } elseif ($rule && $rule->category === 'suit') {
            $result->explain(__('No condonation for suits'), __('Section 5 does not apply to suits; a time-barred suit cannot be saved by showing sufficient cause.'));
        }
        $result->explain(__('Possible exceptions to check'), __('Legal disability such as minority or insanity (ss. 6–8), fraud or concealment (s. 18), written acknowledgment of liability (s. 19), part payment of a debt or interest (s. 20), and continuing wrongs (s. 23).'));
        $result->warn(__('Indicative only. The correct article, the date time starts and any exclusion depend on the facts and on special laws, which override the Limitation Act. Verify before filing.'), 'info');
        $result->reference(__('Limitation Act, 1908'), __('ss. 3, 4, 5, 12, 14, 15, 18, 19, 20 and the First Schedule'));

        return $result->toArray();
    }
}
