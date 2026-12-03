<?php

namespace App\Services\LegalTools\Tools;

use App\Services\LegalTools\Fraction;
use App\Services\LegalTools\Inheritance\InheritanceCalculator;
use App\Services\LegalTools\Money;
use Illuminate\Validation\Validator;

/** Inheritance / Wirasat calculator (engine: InheritanceCalculator). */
class InheritanceTool extends LegalTool
{
    public function key(): string
    {
        return 'inheritance';
    }

    public function category(): string
    {
        return 'inheritance';
    }

    public function name(): string
    {
        return __('Inheritance (Wirasat) calculator');
    }

    public function description(): string
    {
        return __('Islamic inheritance shares under Hanafi or Jafari law with Quranic shares, residuaries, exclusion, ʿAwl and Radd, section 4 MFLO and a printable distribution report.');
    }

    public function icon(): string
    {
        return 'git-fork';
    }

    public function guide(): ?string
    {
        return 'inheritance-wirasat';
    }

    public function about(): array
    {
        return [
            __('Funeral expenses, then debts, then valid bequests (up to one-third) are paid before the heirs take their shares.'),
            __('Quranic shares: Surah An-Nisa 4:11, 4:12 and 4:176. Residuaries take what is left; nearer heirs exclude remoter ones.'),
            __('Section 4, Muslim Family Laws Ordinance, 1961: children of a predeceased son or daughter take the share their parent would have taken.'),
            __('A succession certificate (Succession Act, 1925) or letters of administration may be needed to collect the estate; land is transferred by inheritance mutation.'),
        ];
    }

    public function disclaimer(): string
    {
        return __('Preliminary calculation for information only — not a legally verified inheritance determination, fatwa or court decision. Shares depend on the full facts (all relatives alive at the death, valid marriages, debts, bequests, gifts and disputes). Have every distribution, and every complex case, reviewed by a qualified lawyer before acting on it.');
    }

    public function fields(): array
    {
        $estate = __('Estate');
        $deceased = __('Deceased');
        $children = __('Children and grandchildren');
        $parents = __('Parents and grandparents');
        $siblings = __('Brothers and sisters');
        $others = __('Other relatives');
        $branch = fn (string $label) => [
            $this->field('integer', 'sons', __('Their sons'), ['min' => 0, 'max' => 30, 'default' => 0]),
            $this->field('integer', 'daughters', __('Their daughters'), ['min' => 0, 'max' => 30, 'default' => 0]),
        ];

        return [
            $this->field('segmented', 'school', __('School of law'), ['options' => $this->options(['hanafi' => __('Hanafi (Sunni)'), 'jafari' => __('Jafari (Shia)')]), 'default' => 'hanafi', 'required' => true, 'section' => $deceased, 'hint' => __('The personal law of the deceased applies.')]),
            $this->field('segmented', 'deceased_gender', __('The deceased was'), ['attribute' => __('Gender of the deceased'), 'options' => $this->options(['male' => __('Male'), 'female' => __('Female')]), 'default' => 'male', 'required' => true, 'section' => $deceased]),
            $this->field('toggle', 'apply_s4', __('Apply section 4 MFLO (orphaned grandchildren)'), ['default' => true, 'section' => $deceased, 'always_show' => true, 'hint' => __('Pakistan: children of a son or daughter who died before the deceased take their parent’s share.')]),

            $this->field('money', 'estate_value', __('Total estate value'), ['required' => true, 'section' => $estate, 'width' => 'half', 'hint' => __('Everything the deceased owned at death: land, house, bank balances, gold, business share.')]),
            $this->field('money', 'funeral_expenses', __('Funeral expenses'), ['section' => $estate, 'width' => 'half']),
            $this->field('money', 'debts', __('Debts and liabilities'), ['section' => $estate, 'width' => 'half', 'hint' => __('Including unpaid dower (Haq Mehr) owed to a wife, which is a debt on the estate.')]),
            $this->field('money', 'bequests', __('Bequests (wasiyyat)'), ['section' => $estate, 'width' => 'half', 'hint' => __('Valid up to one-third of the estate after funeral expenses and debts.')]),
            $this->field('toggle', 'bequest_to_heir', __('A bequest is in favour of an heir'), ['section' => $estate, 'visible_if' => ['field' => 'bequests', 'truthy' => true]]),
            $this->field('toggle', 'heirs_consent', __('All heirs consented (after the death) to the bequest'), ['section' => $estate, 'visible_if' => ['field' => 'bequests', 'truthy' => true]]),

            $this->field('toggle', 'husband', __('Husband is alive'), ['section' => __('Spouse'), 'visible_if' => ['field' => 'deceased_gender', 'equals' => 'female']]),
            $this->field('integer', 'wives', __('Number of wives alive'), ['min' => 0, 'max' => 4, 'default' => 0, 'section' => __('Spouse'), 'visible_if' => ['field' => 'deceased_gender', 'equals' => 'male'], 'hint' => __('Include a wife divorced by revocable talaq still in iddat.')]),

            $this->field('integer', 'sons', __('Sons alive'), ['min' => 0, 'max' => 40, 'default' => 0, 'section' => $children, 'width' => 'half']),
            $this->field('integer', 'daughters', __('Daughters alive'), ['min' => 0, 'max' => 40, 'default' => 0, 'section' => $children, 'width' => 'half']),
            $this->field('repeater', 'predeceased_sons', __('Sons who died before the deceased, leaving children'), ['section' => $children, 'add_label' => __('Add predeceased son'), 'item_label' => __('Predeceased son'), 'max_items' => 15, 'fields' => $branch('son')]),
            $this->field('repeater', 'predeceased_daughters', __('Daughters who died before the deceased, leaving children'), ['section' => $children, 'add_label' => __('Add predeceased daughter'), 'item_label' => __('Predeceased daughter'), 'max_items' => 15, 'fields' => $branch('daughter')]),

            $this->field('toggle', 'father', __('Father is alive'), ['section' => $parents, 'width' => 'half']),
            $this->field('toggle', 'mother', __('Mother is alive'), ['section' => $parents, 'width' => 'half']),
            $this->field('toggle', 'paternal_grandfather', __('Paternal grandfather is alive'), ['section' => $parents, 'width' => 'half', 'visible_if' => ['field' => 'father', 'falsy' => true]]),
            $this->field('toggle', 'paternal_grandmother', __('Paternal grandmother is alive'), ['section' => $parents, 'width' => 'half']),
            $this->field('toggle', 'maternal_grandmother', __('Maternal grandmother is alive'), ['section' => $parents, 'width' => 'half', 'visible_if' => ['field' => 'mother', 'falsy' => true]]),

            $this->field('integer', 'full_brothers', __('Full brothers'), ['min' => 0, 'max' => 40, 'default' => 0, 'section' => $siblings, 'width' => 'half', 'hint' => __('Same father and mother.')]),
            $this->field('integer', 'full_sisters', __('Full sisters'), ['min' => 0, 'max' => 40, 'default' => 0, 'section' => $siblings, 'width' => 'half']),
            $this->field('integer', 'paternal_brothers', __('Paternal (consanguine) brothers'), ['min' => 0, 'max' => 40, 'default' => 0, 'section' => $siblings, 'width' => 'half', 'hint' => __('Same father, different mother.')]),
            $this->field('integer', 'paternal_sisters', __('Paternal (consanguine) sisters'), ['min' => 0, 'max' => 40, 'default' => 0, 'section' => $siblings, 'width' => 'half']),
            $this->field('integer', 'maternal_brothers', __('Maternal (uterine) brothers'), ['min' => 0, 'max' => 40, 'default' => 0, 'section' => $siblings, 'width' => 'half', 'hint' => __('Same mother, different father.')]),
            $this->field('integer', 'maternal_sisters', __('Maternal (uterine) sisters'), ['min' => 0, 'max' => 40, 'default' => 0, 'section' => $siblings, 'width' => 'half']),

            $this->field('integer', 'full_nephews', __('Sons of full brothers'), ['min' => 0, 'max' => 60, 'default' => 0, 'section' => $others, 'width' => 'half']),
            $this->field('integer', 'paternal_nephews', __('Sons of paternal brothers'), ['min' => 0, 'max' => 60, 'default' => 0, 'section' => $others, 'width' => 'half']),
            $this->field('integer', 'full_uncles', __('Full paternal uncles (father’s full brothers)'), ['min' => 0, 'max' => 40, 'default' => 0, 'section' => $others, 'width' => 'half']),
            $this->field('integer', 'paternal_uncles', __('Father’s paternal half-brothers'), ['min' => 0, 'max' => 40, 'default' => 0, 'section' => $others, 'width' => 'half']),
            $this->field('integer', 'full_cousins', __('Sons of full paternal uncles'), ['min' => 0, 'max' => 60, 'default' => 0, 'section' => $others, 'width' => 'half']),
            $this->field('integer', 'paternal_cousins', __('Sons of father’s paternal half-brothers'), ['min' => 0, 'max' => 60, 'default' => 0, 'section' => $others, 'width' => 'half']),
            $this->field('toggle', 'other_relatives', __('Other relatives survive (e.g. daughter’s children, maternal uncles or aunts)'), ['section' => $others, 'hint' => __('Distant kindred inherit only when there is no sharer or residuary.')]),
            $this->field('checkboxes', 'complications', __('Special circumstances'), ['section' => $others, 'options' => $this->options([
                'pregnancy' => __('A child of the deceased is expected (pregnancy)'),
                'missing_heir' => __('An heir is missing / whereabouts unknown'),
                'homicide' => __('An heir caused the death'),
                'different_religion' => __('A relative is of a different religion'),
                'simultaneous_death' => __('Relatives died together (order unknown)'),
                'hermaphrodite' => __('An heir is khuntha (intersex)'),
            ])]),
        ];
    }

    protected function after(Validator $validator, array $input): void
    {
        $female = ($input['deceased_gender'] ?? 'male') === 'female';
        if ($female && (int) ($input['wives'] ?? 0) > 0) {
            $this->fail($validator, 'wives', __('A deceased woman cannot leave a wife.'));
        }
        if (! $female && filter_var($input['husband'] ?? false, FILTER_VALIDATE_BOOL)) {
            $this->fail($validator, 'husband', __('A deceased man cannot leave a husband.'));
        }
    }

    public function calculate(array $input): array
    {
        $engine = app(InheritanceCalculator::class)->calculate($input);
        $result = $this->result();
        $estate = $engine['estate'];
        $distributable = $estate['distributable'];

        // Estate steps
        $result->step(__('Gross estate'), Money::format($estate['gross']));
        $estate['funeral'] > 0 && $result->step(__('Less funeral expenses'), Money::format($estate['funeral']));
        $estate['debts'] > 0 && $result->step(__('Less debts'), Money::format($estate['debts']));
        $estate['bequest_requested'] > 0 && $result->step(__('Less valid bequests'), __(':valid of :requested requested (limit one-third: :limit)', ['valid' => Money::format($estate['bequest_valid']), 'requested' => Money::format($estate['bequest_requested']), 'limit' => Money::format($estate['bequest_limit'])]));
        $result->step(__('Distributable estate'), Money::format($distributable));
        foreach ($engine['steps'] as $s) {
            if ($s['label'] !== __('Gross estate')) {
                $result->step($s['label'], $s['detail']);
            }
        }

        // Rows per heir type (and per-branch grandchildren under s. 4)
        $rows = [];
        $chart = [];
        $base = max(1, (int) $engine['base']);
        $branchKey = ['sons' => 'sons', 'daughters' => 'daughters'];
        foreach ($engine['heirs'] as $h) {
            /** @var ?Fraction $share */
            $share = $h['share'];
            $excluded = $h['status'] === 'excluded';
            $branches = $engine['branches'][$branchKey[$h['key']] ?? ''] ?? [];
            $living = $h['count'] - count($branches);
            $perPerson = $share && $h['count'] > 0 && ! $excluded ? $this->perPerson($h, $share, $engine) : null;

            if (in_array($h['key'], ['sons', 'daughters'], true) && $branches) {
                if ($living > 0) {
                    $rows[] = $this->row($h['label'].' ('.__('living').')', $living, $h, $perPerson?->mul($living), $perPerson, $distributable, $base);
                }
                foreach ($branches as $i => $b) {
                    $weights = $b['sons'] * 2 + $b['daughters'];
                    foreach (['sons' => [__('Grandson'), 2], 'daughters' => [__('Granddaughter'), 1]] as $k => [$label, $w]) {
                        if ($b[$k] > 0 && $perPerson) {
                            $each = $perPerson->mul($w)->div($weights);
                            $rows[] = $this->row(__(':label via predeceased :parent :n', ['label' => $label, 'parent' => $h['key'] === 'sons' ? __('son') : __('daughter'), 'n' => $i + 1]), $b[$k], ['status' => 'branch', 'reason' => __('Takes the share of their predeceased parent per stirpes (s. 4 MFLO), a grandson twice a granddaughter.')] + $h, $each->mul($b[$k]), $each, $distributable, $base);
                        }
                    }
                }
            } else {
                $rows[] = $this->row($h['label'], $h['count'], $h, $excluded ? Fraction::zero() : $share, $perPerson, $distributable, $base);
            }
            if ($share && $share->isPositive() && $h['status'] !== 'pending') {
                $chart[] = ['label' => $h['label'], 'value' => Money::round($distributable * $share->toFloat())];
            }
            $result->explain($h['label'].($h['count'] > 1 ? ' × '.$h['count'] : ''), $h['reason'], $excluded ? 'muted' : ($h['status'] === 'pending' ? 'warning' : null));
        }

        // Make the rupee amounts add up exactly to the distributable estate.
        $allocated = array_sum(array_map(fn ($r) => (float) ($r['total'] ?? 0), $rows));
        $drift = Money::round($distributable - $allocated);
        $pending = collect($rows)->contains(fn ($r) => $r['status_key'] === 'pending');
        if (! $pending && abs($drift) > 0 && abs($drift) < 1 && $rows) {
            $largest = collect($rows)->sortByDesc('total')->keys()->first();
            $rows[$largest]['total'] = Money::round($rows[$largest]['total'] + $drift);
        }

        $heirsCount = collect($engine['heirs'])->filter(fn ($h) => $h['status'] !== 'excluded' && $h['status'] !== 'pending' && $h['share'] && $h['share']->isPositive())->sum('count');
        $result->headline(__('Distributable estate'), $distributable, 'money', __(':n heirs share the estate', ['n' => $heirsCount]));
        $result->figure(__('Gross estate'), $estate['gross']);
        $result->figure(__('Funeral expenses and debts'), Money::round($estate['funeral'] + $estate['debts']));
        $result->figure(__('Valid bequests'), $estate['bequest_valid']);
        $result->figure(__('Base (asl al-mas’ala)'), $base, 'number');
        $engine['adjustment'] && $result->figure(__('Adjustment'), match ($engine['adjustment']) {
            'awl' => __('ʿAwl (shares reduced proportionally)'),
            'radd' => __('Radd (surplus returned)'),
            'radd_spouse' => __('Return to spouse'),
            'shortfall' => __('Shortfall borne by daughters'),
            default => $engine['adjustment'],
        }, 'text');

        $result->table(__('Distribution of shares'), [
            ['key' => 'heir', 'label' => __('Heir')],
            ['key' => 'count', 'label' => __('Number'), 'format' => 'number', 'align' => 'end'],
            ['key' => 'status', 'label' => __('Status')],
            ['key' => 'fraction', 'label' => __('Share of estate'), 'format' => 'fraction', 'align' => 'end'],
            ['key' => 'parts', 'label' => __('Parts of :base', ['base' => $base]), 'format' => 'number', 'align' => 'end'],
            ['key' => 'percent', 'label' => __('Percent'), 'format' => 'percent', 'align' => 'end'],
            ['key' => 'each', 'label' => __('Each person'), 'format' => 'money', 'align' => 'end'],
            ['key' => 'total', 'label' => __('Total'), 'format' => 'money', 'align' => 'end'],
        ], array_map(fn ($r) => array_diff_key($r, ['status_key' => true]), $rows), ['heir' => __('Total'), 'percent' => $pending ? null : 100, 'total' => $pending ? null : $distributable]);
        $result->chart(__('Distribution'), $chart);

        $result->status($engine['status']);
        foreach ($engine['warnings'] as $w) {
            $result->warn($w['text'], $w['tone']);
        }
        foreach ($engine['notes'] as $n) {
            $result->note($n);
        }
        if ($engine['status'] === 'manual_review') {
            $result->warn(__('This is a complex case. The figures are indicative only; have the distribution worked out and verified by a qualified lawyer.'), 'danger');
        }
        $result->warn(__('Preliminary calculation — not a legally verified inheritance determination.'), 'info');
        $result->reference(__('Holy Quran, Surah An-Nisa 4:11, 4:12, 4:176'), __('Fixed shares of children, parents, spouses and siblings'));
        $result->reference(__('Muslim Family Laws Ordinance, 1961, s. 4'), __('Succession of children of a predeceased son or daughter'));
        $result->reference(__('Succession Act, 1925, Part X'), __('Succession certificates for debts and securities'));
        $engine['school'] === 'jafari' && $result->reference(__('Shia (Ithna Ashari) law of inheritance'), __('Classes of heirs; no ʿAwl; wife’s share excludes land'));

        return $result->toArray();
    }

    /** Share of one person in the group (residuary males take two parts to a female's one). */
    private function perPerson(array $h, Fraction $share, array $engine): Fraction
    {
        if (in_array($h['key'], ['sons', 'daughters', 'full_brothers', 'full_sisters', 'paternal_brothers', 'paternal_sisters', 'sons_sons', 'sons_daughters'], true) && $h['status'] === 'residuary') {
            return $share->div($h['count']);
        }

        return $share->div(max(1, $h['count']));
    }

    /** @return array<string, mixed> */
    private function row(string $label, int $count, array $h, ?Fraction $total, ?Fraction $each, float $estate, int $base): array
    {
        $status = match ($h['status']) {
            'sharer' => __('Fixed share'),
            'sharer_residuary' => __('Fixed share + residue'),
            'residuary' => __('Residuary'),
            'excluded' => __('Excluded'),
            'branch' => __('Per stirpes (s. 4)'),
            'pending' => __('To be determined'),
            default => $h['status'],
        };

        return [
            'heir' => $label,
            'count' => $count,
            'status' => $status,
            'status_key' => $h['status'],
            'fraction' => $total ? (string) $total : null,
            'parts' => $total && $total->isPositive() ? round($total->toFloat() * $base, 4) : ($total ? 0 : null),
            'percent' => $total ? round($total->toFloat() * 100, 4) : null,
            'each' => $each && $h['status'] !== 'pending' ? Money::round($estate * $each->toFloat()) : null,
            'total' => $total && $h['status'] !== 'pending' ? Money::round($estate * $total->toFloat()) : null,
        ];
    }
}
