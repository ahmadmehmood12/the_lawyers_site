<?php

namespace App\Services\LegalTools\Tools;

use App\Services\LegalTools\Money;
use Carbon\Carbon;
use Illuminate\Validation\Validator;

/** Simple or compound interest / mark-up between two dates, with a year-by-year schedule. */
class InterestTool extends LegalTool
{
    public function key(): string
    {
        return 'legal-interest';
    }

    public function category(): string
    {
        return 'court';
    }

    public function name(): string
    {
        return __('Legal interest calculator');
    }

    public function description(): string
    {
        return __('Simple or compound interest (mark-up) on a principal between two dates, with a detailed period-by-period calculation.');
    }

    public function icon(): string
    {
        return 'percent';
    }

    public function about(): array
    {
        return [
            __('Whether interest or mark-up is payable, and at what rate, depends on the contract, the decree and the governing law (e.g. s. 34 CPC; the Financial Institutions (Recovery of Finances) Ordinance, 2001 for banking finance).'),
            __('Compound interest is not allowed unless the contract or the law provides for it.'),
        ];
    }

    public function fields(): array
    {
        return [
            $this->field('money', 'principal', __('Principal amount'), ['required' => true, 'min' => 1, 'section' => __('Amount'), 'width' => 'half']),
            $this->field('percent', 'rate', __('Rate per year'), ['required' => true, 'min' => 0, 'max' => 100, 'step' => 0.01, 'section' => __('Amount'), 'width' => 'half', 'suffix' => '%']),
            $this->field('date', 'start_date', __('From'), ['required' => true, 'section' => __('Period'), 'width' => 'half']),
            $this->field('date', 'end_date', __('To'), ['required' => true, 'section' => __('Period'), 'width' => 'half', 'hint' => __('e.g. the date of the decree or of payment.')]),
            $this->field('segmented', 'method', __('Method'), ['options' => $this->options(['simple' => __('Simple'), 'compound' => __('Compound')]), 'default' => 'simple', 'required' => true, 'section' => __('Method')]),
            $this->field('select', 'frequency', __('Compounded'), ['options' => $this->options(['12' => __('Monthly'), '4' => __('Quarterly'), '2' => __('Half-yearly'), '1' => __('Yearly')]), 'default' => '1', 'section' => __('Method'), 'width' => 'half', 'visible_if' => ['field' => 'method', 'equals' => 'compound']]),
            $this->field('select', 'day_count', __('Day count'), ['options' => $this->options(['365' => __('Actual / 365'), '360' => __('Actual / 360')]), 'default' => '365', 'section' => __('Method'), 'width' => 'half']),
        ];
    }

    protected function after(Validator $validator, array $input): void
    {
        if (! empty($input['start_date']) && ! empty($input['end_date']) && strtotime((string) $input['end_date']) <= strtotime((string) $input['start_date'])) {
            $this->fail($validator, 'end_date', __('The end date must be after the start date.'));
        }
    }

    public function calculate(array $input): array
    {
        $result = $this->result();
        $start = Carbon::parse($input['start_date']);
        $end = Carbon::parse($input['end_date']);
        $days = (int) $start->diffInDays($end);
        $basis = (int) ($input['day_count'] ?? 365);
        $p = (float) $input['principal'];
        $r = (float) $input['rate'] / 100;
        $years = $days / $basis;
        $rows = [];

        if ($input['method'] === 'compound') {
            $n = (int) ($input['frequency'] ?? 1);
            $amount = $p * ((1 + $r / $n) ** ($n * $years));
            $formula = __('A = P × (1 + r/n)^(n × t) = :p × (1 + :r/:n)^(:n × :t)', ['p' => Money::format($p), 'r' => $input['rate'].'%', 'n' => $n, 't' => round($years, 4)]);
            $cursor = $start->copy();
            $balance = $p;
            while ($cursor->lt($end) && count($rows) < 60) {
                $next = $cursor->copy()->addYear()->min($end);
                $t = $cursor->diffInDays($next) / $basis;
                $closing = $balance * ((1 + $r / $n) ** ($n * $t));
                $rows[] = ['period' => $cursor->toDateString().' – '.$next->toDateString(), 'days' => (int) $cursor->diffInDays($next), 'opening' => Money::round($balance), 'interest' => Money::round($closing - $balance), 'closing' => Money::round($closing)];
                $balance = $closing;
                $cursor = $next;
            }
        } else {
            $amount = $p * (1 + $r * $years);
            $formula = __('I = P × r × t = :p × :r × :days/:basis days', ['p' => Money::format($p), 'r' => $input['rate'].'%', 'days' => $days, 'basis' => $basis]);
            $cursor = $start->copy();
            while ($cursor->lt($end) && count($rows) < 60) {
                $next = $cursor->copy()->addYear()->min($end);
                $d = (int) $cursor->diffInDays($next);
                $rows[] = ['period' => $cursor->toDateString().' – '.$next->toDateString(), 'days' => $d, 'opening' => Money::round($p), 'interest' => Money::round($p * $r * $d / $basis), 'closing' => null];
                $cursor = $next;
            }
        }
        $interest = Money::round($amount - $p);

        $result->headline(__('Interest'), $interest, 'money', __(':days days at :rate% a year (:method)', ['days' => $days, 'rate' => $input['rate'], 'method' => $input['method'] === 'compound' ? __('compound') : __('simple')]));
        $result->figure(__('Principal'), $p);
        $result->figure(__('Total payable'), Money::round($amount));
        $result->figure(__('Period'), __(':days days (:years years)', ['days' => $days, 'years' => round($years, 3)]), 'text');
        $result->step(__('Formula'), $formula);
        $result->step(__('Result'), __('Interest :i, total :t', ['i' => Money::format($interest), 't' => Money::format($amount)]));
        $result->table(__('Year by year'), [
            ['key' => 'period', 'label' => __('Period')], ['key' => 'days', 'label' => __('Days'), 'format' => 'number', 'align' => 'end'],
            ['key' => 'opening', 'label' => __('Opening'), 'format' => 'money', 'align' => 'end'], ['key' => 'interest', 'label' => __('Interest'), 'format' => 'money', 'align' => 'end'],
            ...($input['method'] === 'compound' ? [['key' => 'closing', 'label' => __('Closing'), 'format' => 'money', 'align' => 'end']] : []),
        ], $rows, ['period' => __('Total'), 'days' => $days, 'interest' => $interest]);
        $input['method'] === 'compound' && $result->warn(__('Use compound interest only where the contract or the law provides for it.'));
        $result->warn(__('Riba-related law in Pakistan is evolving (including the Federal Shariat Court’s 2022 judgment on riba). Confirm what the contract, decree and current law allow.'), 'info');
        $result->reference(__('Code of Civil Procedure, 1908, s. 34'), __('Interest in money decrees'));
        $result->reference(__('Interest Act, 1839'), __('Interest on debts and sums certain'));

        return $result->toArray();
    }
}
