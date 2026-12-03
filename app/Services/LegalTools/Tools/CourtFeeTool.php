<?php

namespace App\Services\LegalTools\Tools;

use App\Models\LegalRule;
use App\Services\LegalTools\RuleBook;
use App\Services\LegalTools\RuleFormula;
use Carbon\Carbon;

/**
 * Court fee calculator. Fees differ by province, court, case category, valuation and amendments,
 * so every fee comes from a published `court_fee` rule (fixed, ad valorem percentage or slabs with
 * minimum / maximum) with its provision, schedule and effective date. No universal formula, and no
 * figure is produced when no rule applies: the result says manual verification is required.
 */
class CourtFeeTool extends LegalTool
{
    public const COURT_TYPES = ['civil_court', 'district_court', 'family_court', 'high_court', 'supreme_court', 'banking_court', 'rent_tribunal', 'revenue_court', 'other'];

    public const CATEGORIES = ['civil_suit', 'declaration', 'recovery', 'injunction', 'family', 'appeal', 'revision', 'execution', 'miscellaneous', 'probate_succession', 'other'];

    public function key(): string
    {
        return 'court-fee';
    }

    public function category(): string
    {
        return 'court';
    }

    public function name(): string
    {
        return __('Court fee calculator');
    }

    public function description(): string
    {
        return __('Court fee by province, court, case category and suit valuation from the published fee schedules, with the formula, provision and effective date.');
    }

    public function icon(): string
    {
        return 'stamp';
    }

    public function about(): array
    {
        return [
            __('Court fees are levied under the Court Fees Act, 1870 as amended by each province: ad valorem fees on a valuation (Schedule I) and fixed fees (Schedule II).'),
            __('Valuation of suits follows section 7 of the Court Fees Act and the Suits Valuation Act, 1887.'),
            __('Fees and caps change through Finance Acts; each rule shows the date from which it applies.'),
        ];
    }

    public static function courtTypeLabel(?string $type): string
    {
        return match ($type) {
            'civil_court' => __('Civil Judge'),
            'district_court' => __('District / Additional District Judge'),
            'family_court' => __('Family Court'),
            'high_court' => __('High Court'),
            'supreme_court' => __('Supreme Court'),
            'banking_court' => __('Banking Court'),
            'rent_tribunal' => __('Rent Tribunal / Controller'),
            'revenue_court' => __('Revenue Court'),
            default => __('Other court or tribunal'),
        };
    }

    public static function categoryLabel(?string $category): string
    {
        return match ($category) {
            'civil_suit' => __('Civil suit (money / property)'),
            'declaration' => __('Declaration suit'),
            'recovery' => __('Recovery suit'),
            'injunction' => __('Injunction suit'),
            'family' => __('Family suit'),
            'appeal' => __('Appeal'),
            'revision' => __('Revision'),
            'execution' => __('Execution application'),
            'miscellaneous' => __('Miscellaneous application'),
            'probate_succession' => __('Probate / succession'),
            default => __('Other'),
        };
    }

    public function fields(): array
    {
        $rules = app(RuleBook::class)->options('court_fee');

        return [
            $this->field('select', 'jurisdiction', __('Province / territory'), ['options' => LegalRule::jurisdictionOptions(false), 'default' => 'punjab', 'required' => true, 'section' => __('Court'), 'width' => 'half']),
            $this->field('select', 'court_type', __('Court'), ['options' => array_map(fn ($c) => ['value' => $c, 'label' => self::courtTypeLabel($c)], self::COURT_TYPES), 'default' => 'civil_court', 'required' => true, 'section' => __('Court'), 'width' => 'half']),
            $this->field('select', 'case_category', __('Case category'), ['options' => array_map(fn ($c) => ['value' => $c, 'label' => self::categoryLabel($c)], self::CATEGORIES), 'default' => 'civil_suit', 'required' => true, 'section' => __('Matter'), 'width' => 'half']),
            $this->field('select', 'rule_id', __('Suit type / schedule entry'), ['options' => $rules, 'filter_by' => ['jurisdiction' => 'jurisdiction', 'category' => 'case_category', 'court_type' => 'court_type'], 'section' => __('Matter'), 'width' => 'half', 'placeholder' => __('Choose the matching entry'), 'hint' => __('Only fee rules published for the chosen province, court and category are listed.')]),
            $this->field('money', 'valuation', __('Suit / appeal valuation'), ['section' => __('Matter'), 'width' => 'half', 'hint' => __('Value for court-fee purposes (s. 7 Court Fees Act). Not needed for fixed fees.')]),
            $this->field('date', 'filing_date', __('Filing date'), ['section' => __('Matter'), 'width' => 'half', 'hint' => __('The schedule in force on this day is used (default today).')]),
        ];
    }

    public function calculate(array $input): array
    {
        $result = $this->result();
        $on = ! empty($input['filing_date']) ? Carbon::parse($input['filing_date']) : today();
        $book = app(RuleBook::class);
        $rule = $book->find('court_fee', $input['rule_id'] ?? null, $on);
        $province = LegalRule::jurisdictionLabel($input['jurisdiction']);
        $context = __(':court, :category, :province', ['court' => self::courtTypeLabel($input['court_type']), 'category' => self::categoryLabel($input['case_category']), 'province' => $province]);

        if ($rule && ! in_array($rule->jurisdiction, [$input['jurisdiction'], 'federal'], true)) {
            $rule = null;
        }
        if (! $rule) {
            $available = $book->rules('court_fee', $input['jurisdiction'], $on)->where('category', $input['case_category'])->count();
            $result->status('no_rule')->headline(__('Court fee'), __('Manual verification required'), 'text', $context);
            $result->warn($available
                ? __('Choose the suit type / schedule entry that matches the matter. If none matches, the fee must be verified manually from the current schedule.')
                : __('No published court fee rule matches :context on :date. The correct fee cannot be determined here and must be verified manually from the Court Fees Act, 1870 as amended for the province and the latest notification.', ['context' => $context, 'date' => $on->toDateString()]), 'danger');
            $result->reference(__('Court Fees Act, 1870'), __('Schedule I (ad valorem fees) and Schedule II (fixed fees), as amended by the province'));
            $result->reference(__('Suits Valuation Act, 1887'), __('Valuation of suits for court fee and jurisdiction'));

            return $result->toArray();
        }

        $config = $rule->config;
        $valuation = (float) ($input['valuation'] ?? 0);
        if (($config['type'] ?? '') !== 'fixed' && $valuation <= 0) {
            $result->status('no_rule')->headline(__('Court fee'), __('Valuation needed'), 'text', $rule->localized('name'));
            $result->warn(__('This fee is ad valorem: enter the suit valuation.'), 'warning');
            $result->rule($rule->toCalculator());

            return $result->toArray();
        }

        $eval = app(RuleFormula::class)->evaluate($config, $valuation);
        $result->rule($rule->toCalculator());
        if (! $eval['complete']) {
            $result->status('no_rule')->headline(__('Court fee'), __('Manual verification required'), 'text', $rule->localized('name'));
            $result->warn(__('The fee rule “:name” is incomplete (:why). The fee must be verified manually.', ['name' => $rule->localized('name'), 'why' => $eval['formula']]), 'danger');

            return $result->toArray();
        }

        $result->headline(__('Court fee payable'), $eval['amount'], 'money', $rule->localized('name'));
        ($config['type'] ?? '') !== 'fixed' && $result->figure(__('Valuation'), $valuation);
        $result->figure(__('Fee type'), match ($config['type'] ?? '') {
            'fixed' => __('Fixed fee'),
            'percentage' => __('Ad valorem (percentage)'),
            'slabs' => __('Ad valorem (slabs)'),
            default => __('Other'),
        }, 'text');
        is_numeric($config['min'] ?? null) && $result->figure(__('Minimum fee'), (float) $config['min']);
        is_numeric($config['max'] ?? null) && $result->figure(__('Maximum fee (cap)'), (float) $config['max']);
        $result->figure(__('Schedule in force from'), $rule->effective_from?->toDateString() ?? __('Not stated'), $rule->effective_from ? 'date' : 'text');
        $result->step(__('Formula'), $eval['formula']);
        foreach ($eval['steps'] as $s) {
            $result->step(__('Calculation'), $s);
        }
        if (($config['type'] ?? '') === 'slabs' && ! empty($config['slabs'])) {
            $result->table(__('Fee schedule'), [
                ['key' => 'from', 'label' => __('Above'), 'format' => 'money', 'align' => 'end'], ['key' => 'to', 'label' => __('Up to'), 'format' => 'money', 'align' => 'end'],
                ['key' => 'base', 'label' => __('Base fee'), 'format' => 'money', 'align' => 'end'], ['key' => 'rate', 'label' => __('Rate on excess'), 'format' => 'percent', 'align' => 'end'],
                ['key' => 'per_amount', 'label' => __('Fee per step'), 'format' => 'money', 'align' => 'end'], ['key' => 'per', 'label' => __('Step'), 'format' => 'money', 'align' => 'end'],
            ], array_map(fn ($s) => ['from' => $s['from'] ?? 0, 'to' => $s['to'] ?? null, 'base' => $s['base'] ?? 0, 'rate' => $s['rate'] ?? null, 'per_amount' => $s['per_amount'] ?? null, 'per' => $s['per'] ?? null], $config['slabs']));
        }
        foreach ($config['exemptions'] ?? [] as $exemption) {
            $result->note(__('Exemption: :text', ['text' => $exemption]));
        }
        $rule->legal_provision && $result->reference($rule->legal_provision, $rule->schedule_reference ?? '');
        $result->warn(__('Check the valuation and the fee with the court’s office before filing. Insufficient court fee can lead to the plaint being returned or rejected (Order VII, Rule 11(c) CPC) after time is given to make it good.'), 'info');

        return $result->toArray();
    }
}
