<?php

namespace App\Services\LegalTools\Inheritance;

use App\Services\LegalTools\Fraction;

/**
 * Islamic inheritance (Wirasat / Faraid) engine for Pakistan (docs/Modules/Legal-Tools.md#inheritance).
 *
 * Hanafi (Sunni) rules, fully: Quranic fixed shares (Quran 4:11, 4:12, 4:176), residuaries (asaba,
 * incl. sisters with daughters), exclusion (hajb), the Umariyyatan cases, ʿAwl (proportional
 * reduction) and Radd (return of surplus to blood sharers, never to a spouse while one remains).
 * Jafari (Shia Ithna Ashari): first-class heirs only (spouse, parents, children); anything else is
 * returned as "manual review" without figures. Pakistan: section 4 of the Muslim Family Laws
 * Ordinance, 1961 (children of a predeceased son or daughter take the share their parent would
 * have taken, per stirpes) is applied when `apply_s4` is on.
 *
 * Every figure is exact (Fraction) until money is rounded at the end. The result is a
 * preliminary calculation, never a legally verified determination.
 */
class InheritanceCalculator
{
    /** @var array<string, array<string, mixed>> */
    private array $heirs = [];

    /** @var list<array{tone: string, text: string}> */
    private array $warnings = [];

    /** @var list<string> */
    private array $notes = [];

    /** @var list<array{label: string, detail: string}> */
    private array $steps = [];

    private bool $manualReview = false;

    /** @var array{sons: list<array{sons: int, daughters: int}>, daughters: list<array{sons: int, daughters: int}>} */
    private array $branches = ['sons' => [], 'daughters' => []];

    /**
     * @param  array<string, mixed>  $input  See InheritanceTool::fields() for the keys.
     * @return array<string, mixed>
     */
    public function calculate(array $input): array
    {
        $this->heirs = [];
        $this->warnings = [];
        $this->notes = [];
        $this->steps = [];
        $this->manualReview = false;
        $this->branches = ['sons' => [], 'daughters' => []];

        $in = $this->normalise($input);
        $estate = $this->estate($in);
        $this->complications($in);

        $adjustment = $in['school'] === 'jafari' ? $this->jafari($in) : $this->hanafi($in);

        return [
            'status' => $this->manualReview ? 'manual_review' : 'ok',
            'school' => $in['school'],
            'apply_s4' => $in['apply_s4'],
            'estate' => $estate,
            'heirs' => array_values($this->heirs),
            'adjustment' => $adjustment,
            'branches' => $this->branches,
            'base' => Fraction::commonDenominator(array_map(fn ($h) => $h['share'], array_filter($this->heirs, fn ($h) => $h['share'] instanceof Fraction))),
            'steps' => $this->steps,
            'warnings' => $this->warnings,
            'notes' => $this->notes,
        ];
    }

    /** @param  array<string, mixed>  $input
     * @return array<string, mixed> */
    private function normalise(array $input): array
    {
        $int = fn (string $k, int $max = 99) => max(0, min($max, (int) ($input[$k] ?? 0)));
        $bool = fn (string $k) => filter_var($input[$k] ?? false, FILTER_VALIDATE_BOOL);
        $branches = function (string $k) use ($input): array {
            return array_values(array_filter(array_map(fn ($b) => ['sons' => max(0, (int) ($b['sons'] ?? 0)), 'daughters' => max(0, (int) ($b['daughters'] ?? 0))], is_array($input[$k] ?? null) ? $input[$k] : []), fn ($b) => $b['sons'] + $b['daughters'] > 0));
        };
        $female = ($input['deceased_gender'] ?? 'male') === 'female';

        return [
            'school' => ($input['school'] ?? 'hanafi') === 'jafari' ? 'jafari' : 'hanafi',
            'apply_s4' => array_key_exists('apply_s4', $input) ? $bool('apply_s4') : true,
            'female' => $female,
            'estate_value' => max(0.0, (float) ($input['estate_value'] ?? 0)),
            'funeral_expenses' => max(0.0, (float) ($input['funeral_expenses'] ?? 0)),
            'debts' => max(0.0, (float) ($input['debts'] ?? 0)),
            'bequests' => max(0.0, (float) ($input['bequests'] ?? 0)),
            'bequest_to_heir' => $bool('bequest_to_heir'),
            'heirs_consent' => $bool('heirs_consent'),
            'husband' => $female && $bool('husband'),
            'wives' => $female ? 0 : $int('wives', 4),
            'sons' => $int('sons'),
            'daughters' => $int('daughters'),
            'predeceased_sons' => $branches('predeceased_sons'),
            'predeceased_daughters' => $branches('predeceased_daughters'),
            'father' => $bool('father'),
            'mother' => $bool('mother'),
            'paternal_grandfather' => $bool('paternal_grandfather'),
            'paternal_grandmother' => $bool('paternal_grandmother'),
            'maternal_grandmother' => $bool('maternal_grandmother'),
            'full_brothers' => $int('full_brothers'),
            'full_sisters' => $int('full_sisters'),
            'paternal_brothers' => $int('paternal_brothers'),
            'paternal_sisters' => $int('paternal_sisters'),
            'maternal_brothers' => $int('maternal_brothers'),
            'maternal_sisters' => $int('maternal_sisters'),
            'full_nephews' => $int('full_nephews'),
            'paternal_nephews' => $int('paternal_nephews'),
            'full_uncles' => $int('full_uncles'),
            'paternal_uncles' => $int('paternal_uncles'),
            'full_cousins' => $int('full_cousins'),
            'paternal_cousins' => $int('paternal_cousins'),
            'other_relatives' => $bool('other_relatives'),
            'complications' => array_values(array_intersect(is_array($input['complications'] ?? null) ? $input['complications'] : [], ['pregnancy', 'missing_heir', 'homicide', 'different_religion', 'simultaneous_death', 'hermaphrodite'])),
        ];
    }

    /**
     * Funeral expenses, then debts, then valid bequests (max one-third) come out before distribution.
     *
     * @param  array<string, mixed>  $in
     * @return array<string, mixed>
     */
    private function estate(array $in): array
    {
        $gross = round($in['estate_value'], 2);
        $funeral = round(min($in['funeral_expenses'], $gross), 2);
        $debts = round(min($in['debts'], $gross - $funeral), 2);
        $net = round($gross - $funeral - $debts, 2);
        $third = round($net / 3, 2);
        $requested = round($in['bequests'], 2);
        $valid = $requested;

        $this->steps[] = ['label' => __('Gross estate'), 'detail' => (string) $gross];
        if ($in['estate_value'] <= $in['funeral_expenses'] + $in['debts'] && $in['estate_value'] > 0) {
            $this->warnings[] = ['tone' => 'danger', 'text' => __('Funeral expenses and debts equal or exceed the estate. Nothing is left to distribute; creditors are paid first and heirs are not personally liable for the shortfall.')];
        }
        if ($requested > 0) {
            if ($in['bequest_to_heir'] && $in['school'] === 'hanafi' && ! $in['heirs_consent']) {
                $valid = 0.0;
                $this->warnings[] = ['tone' => 'warning', 'text' => __('A bequest (wasiyyat) in favour of an heir is not valid under Hanafi law unless the other heirs consent after the death. It has been left out of the calculation.')];
            } elseif ($requested > $third && ! $in['heirs_consent']) {
                $valid = $third;
                $this->warnings[] = ['tone' => 'warning', 'text' => __('Bequests are limited to one-third of the estate after funeral expenses and debts. The excess needs the consent of the heirs, so only one-third has been deducted.')];
            }
            if ($in['bequest_to_heir'] && $in['school'] === 'jafari') {
                $this->notes[] = __('Under Jafari law a bequest to an heir is valid within one-third of the estate without the consent of the other heirs.');
            }
        }
        $valid = round(min($valid, $net), 2);
        $distributable = round(max(0, $net - $valid), 2);

        return [
            'gross' => $gross,
            'funeral' => $funeral,
            'debts' => $debts,
            'net' => $net,
            'bequest_requested' => $requested,
            'bequest_limit' => $third,
            'bequest_valid' => $valid,
            'distributable' => $distributable,
        ];
    }

    /** @param  array<string, mixed>  $in */
    private function complications(array $in): void
    {
        $messages = [
            'pregnancy' => __('A child of the deceased is expected. The unborn child’s share must be reserved until birth; the shares below may change.'),
            'missing_heir' => __('An heir is missing (mafqood). Their share is held back until their death is established or a court presumes it; review the shares with a lawyer.'),
            'homicide' => __('An heir who unlawfully caused the death of the deceased is excluded from inheritance. Do not count that person above, and have the exclusion confirmed.'),
            'different_religion' => __('A non-Muslim relative does not inherit from a Muslim (and vice versa). Do not count that person above, and have the facts confirmed.'),
            'simultaneous_death' => __('Where relatives die together and the order of death is unknown, they do not inherit from each other. Calculate each estate separately and have it reviewed.'),
            'hermaphrodite' => __('A khuntha (intersex) heir is given special treatment in fiqh; this calculator cannot apply it.'),
        ];
        foreach ($in['complications'] as $c) {
            $this->warnings[] = ['tone' => 'danger', 'text' => $messages[$c]];
            if (in_array($c, ['pregnancy', 'missing_heir', 'simultaneous_death', 'hermaphrodite'], true)) {
                $this->manualReview = true;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $in
     */
    private function hanafi(array $in): ?string
    {
        [$sons, $daughters, $sonsSons, $sonsDaughters] = $this->descendants($in);
        $desc = $sons + $daughters + $sonsSons + $sonsDaughters > 0;
        $maleDesc = $sons + $sonsSons > 0;
        $femaleDesc = $daughters > 0 || $sonsDaughters > 0;
        $father = $in['father'];
        $grandfather = $in['paternal_grandfather'] && ! $father;
        $siblings = $in['full_brothers'] + $in['full_sisters'] + $in['paternal_brothers'] + $in['paternal_sisters'] + $in['maternal_brothers'] + $in['maternal_sisters'];
        $spouseKey = null;

        // Spouse (Quran 4:12)
        if ($in['husband']) {
            $spouseKey = 'husband';
            $this->sharer('husband', __('Husband'), 1, 'male', $desc ? Fraction::of(1, 4) : Fraction::of(1, 2),
                $desc ? __('One-quarter because the deceased left a child or a son’s child (Quran 4:12).') : __('One-half because the deceased left no child or son’s child (Quran 4:12).'));
        }
        if ($in['wives'] > 0) {
            $spouseKey = 'wives';
            $this->sharer('wives', $in['wives'] > 1 ? __('Wives') : __('Wife'), $in['wives'], 'female', $desc ? Fraction::of(1, 8) : Fraction::of(1, 4),
                ($desc ? __('One-eighth because the deceased left a child or a son’s child (Quran 4:12).') : __('One-quarter because the deceased left no child or son’s child (Quran 4:12).')).($in['wives'] > 1 ? ' '.__('Shared equally between the wives.') : ''));
        }

        // Father / true grandfather (Quran 4:11)
        foreach (['father' => $father, 'paternal_grandfather' => $grandfather] as $key => $present) {
            $label = $key === 'father' ? __('Father') : __('Paternal grandfather');
            if ($key === 'paternal_grandfather' && $in['paternal_grandfather'] && $father) {
                $this->excluded($key, $label, 1, 'male', __('Father'));

                continue;
            }
            if (! $present) {
                continue;
            }
            if ($maleDesc) {
                $this->sharer($key, $label, 1, 'male', Fraction::of(1, 6), __('One-sixth because the deceased left a son or son’s son (Quran 4:11).'));
            } elseif ($desc) {
                $this->sharer($key, $label, 1, 'male', Fraction::of(1, 6), __('One-sixth as a sharer because the deceased left only female descendants, plus the residue as the nearest male agnate (Quran 4:11; asaba).'), residuary: true);
            } else {
                $this->residuary($key, $label, 1, 'male', __('Takes the residue as the nearest male agnate because there are no descendants.'));
            }
        }
        if ($grandfather && $siblings > 0 && ($in['full_brothers'] + $in['full_sisters'] + $in['paternal_brothers'] + $in['paternal_sisters']) > 0) {
            $this->notes[] = __('Following Imam Abu Hanifa, the paternal grandfather excludes full and consanguine brothers and sisters. Imams Abu Yusuf and Muhammad let them share with him; a court may be asked to apply either view.');
            $this->manualReview = true;
        }

        // Mother (Quran 4:11) incl. the Umariyyatan
        if ($in['mother']) {
            $umariyyatan = $father && ! $desc && $siblings < 2 && $spouseKey !== null;
            if ($desc) {
                $this->sharer('mother', __('Mother'), 1, 'female', Fraction::of(1, 6), __('One-sixth because the deceased left a child or a son’s child (Quran 4:11).'));
            } elseif ($siblings >= 2) {
                $this->sharer('mother', __('Mother'), 1, 'female', Fraction::of(1, 6), __('One-sixth because the deceased left two or more brothers or sisters, even if they themselves are excluded (Quran 4:11).'));
            } elseif ($umariyyatan) {
                $spouseShare = $this->heirs[$spouseKey]['fixed'];
                $this->sharer('mother', __('Mother'), 1, 'female', Fraction::one()->sub($spouseShare)->div(3), __('One-third of what remains after the spouse’s share (the Umariyyatan rule, followed by the Hanafi school), so that the father receives twice the mother.'));
                $this->notes[] = __('Umariyyatan case applied: spouse, father and mother only.');
            } else {
                $this->sharer('mother', __('Mother'), 1, 'female', Fraction::of(1, 3), __('One-third because the deceased left no child or son’s child and fewer than two brothers or sisters (Quran 4:11).'));
            }
        }

        // True grandmothers share 1/6
        $grandmothers = [];
        if ($in['maternal_grandmother']) {
            $in['mother'] ? $this->excluded('maternal_grandmother', __('Maternal grandmother'), 1, 'female', __('Mother')) : $grandmothers[] = 'maternal_grandmother';
        }
        if ($in['paternal_grandmother']) {
            if ($in['mother']) {
                $this->excluded('paternal_grandmother', __('Paternal grandmother'), 1, 'female', __('Mother'));
            } elseif ($father) {
                $this->excluded('paternal_grandmother', __('Paternal grandmother'), 1, 'female', __('Father'));
            } else {
                $grandmothers[] = 'paternal_grandmother';
            }
        }
        foreach ($grandmothers as $g) {
            $this->sharer($g, $g === 'maternal_grandmother' ? __('Maternal grandmother') : __('Paternal grandmother'), 1, 'female', Fraction::of(1, 6)->div(count($grandmothers)),
                count($grandmothers) > 1 ? __('The true grandmothers share one-sixth equally because the mother is not alive.') : __('One-sixth because the mother is not alive.'));
        }

        // Children
        if ($sons > 0) {
            $this->residuary('sons', $sons > 1 ? __('Sons') : __('Son'), $sons, 'male', __('Residuary: the son takes what remains after the fixed shares; a son takes twice a daughter (Quran 4:11).'));
            if ($daughters > 0) {
                $this->residuary('daughters', $daughters > 1 ? __('Daughters') : __('Daughter'), $daughters, 'female', __('Residuary with the son: each daughter takes half a son’s share (Quran 4:11).'));
            }
        } elseif ($daughters > 0) {
            $this->sharer('daughters', $daughters > 1 ? __('Daughters') : __('Daughter'), $daughters, 'female', $daughters === 1 ? Fraction::of(1, 2) : Fraction::of(2, 3),
                $daughters === 1 ? __('One-half: a single daughter with no son (Quran 4:11).') : __('Two-thirds shared equally: two or more daughters with no son (Quran 4:11).'));
        }

        // Son's children (only when section 4 MFLO is not applied)
        if ($sonsSons + $sonsDaughters > 0) {
            if ($sons > 0) {
                $sonsSons > 0 && $this->excluded('sons_sons', __('Son’s sons'), $sonsSons, 'male', __('Son'));
                $sonsDaughters > 0 && $this->excluded('sons_daughters', __('Son’s daughters'), $sonsDaughters, 'female', __('Son'));
            } elseif ($sonsSons > 0) {
                $this->residuary('sons_sons', __('Son’s sons'), $sonsSons, 'male', __('Residuary: a son’s son stands in place of a son when there is no son.'));
                $sonsDaughters > 0 && $this->residuary('sons_daughters', __('Son’s daughters'), $sonsDaughters, 'female', __('Residuary with the son’s son, taking half his share.'));
            } elseif ($daughters === 0) {
                $this->sharer('sons_daughters', __('Son’s daughters'), $sonsDaughters, 'female', $sonsDaughters === 1 ? Fraction::of(1, 2) : Fraction::of(2, 3), __('Take the daughters’ share because there is no son or daughter.'));
            } elseif ($daughters === 1) {
                $this->sharer('sons_daughters', __('Son’s daughters'), $sonsDaughters, 'female', Fraction::of(1, 6), __('One-sixth to complete two-thirds with the single daughter (takmila).'));
            } else {
                $this->excluded('sons_daughters', __('Son’s daughters'), $sonsDaughters, 'female', __('Two daughters'));
            }
        }

        // Uterine brothers and sisters (Quran 4:12), male and female equal
        $uterine = $in['maternal_brothers'] + $in['maternal_sisters'];
        if ($uterine > 0) {
            $blocker = $desc ? __('Descendants of the deceased') : ($father ? __('Father') : ($grandfather ? __('Paternal grandfather') : null));
            if ($blocker) {
                $this->excluded('uterine', __('Uterine brothers and sisters'), $uterine, 'mixed', $blocker);
            } else {
                $this->sharer('uterine', __('Uterine brothers and sisters'), $uterine, 'mixed', $uterine === 1 ? Fraction::of(1, 6) : Fraction::of(1, 3),
                    $uterine === 1 ? __('One-sixth: a single uterine sibling (Quran 4:12).') : __('One-third shared equally between males and females (Quran 4:12).'));
            }
        }

        // Full and consanguine brothers and sisters (Quran 4:176)
        $siblingBlocker = $sons > 0 ? __('Son') : ($sonsSons > 0 ? __('Son’s son') : ($father ? __('Father') : ($grandfather ? __('Paternal grandfather') : null)));
        $fullSisterResiduary = false;
        if ($in['full_brothers'] + $in['full_sisters'] > 0) {
            if ($siblingBlocker) {
                $in['full_brothers'] > 0 && $this->excluded('full_brothers', __('Full brothers'), $in['full_brothers'], 'male', $siblingBlocker);
                $in['full_sisters'] > 0 && $this->excluded('full_sisters', __('Full sisters'), $in['full_sisters'], 'female', $siblingBlocker);
            } elseif ($in['full_brothers'] > 0) {
                $this->residuary('full_brothers', __('Full brothers'), $in['full_brothers'], 'male', __('Residuary: nearest male agnates after descendants and father.'));
                $in['full_sisters'] > 0 && $this->residuary('full_sisters', __('Full sisters'), $in['full_sisters'], 'female', __('Residuary with the full brother, taking half his share (Quran 4:176).'));
            } elseif ($femaleDesc) {
                $fullSisterResiduary = true;
                $this->residuary('full_sisters', __('Full sisters'), $in['full_sisters'], 'female', __('Residuary together with the daughter(s) (asaba ma’a ghayrihi).'));
            } else {
                $this->sharer('full_sisters', __('Full sisters'), $in['full_sisters'], 'female', $in['full_sisters'] === 1 ? Fraction::of(1, 2) : Fraction::of(2, 3),
                    $in['full_sisters'] === 1 ? __('One-half: a single full sister with no brother, descendant or father (Quran 4:176).') : __('Two-thirds shared: two or more full sisters (Quran 4:176).'));
            }
        }
        if ($in['paternal_brothers'] + $in['paternal_sisters'] > 0) {
            $blocker = $siblingBlocker ?? ($in['full_brothers'] > 0 ? __('Full brother') : ($fullSisterResiduary ? __('Full sister (residuary with daughters)') : null));
            if ($blocker) {
                $in['paternal_brothers'] > 0 && $this->excluded('paternal_brothers', __('Consanguine (paternal) brothers'), $in['paternal_brothers'], 'male', $blocker);
                $in['paternal_sisters'] > 0 && $this->excluded('paternal_sisters', __('Consanguine (paternal) sisters'), $in['paternal_sisters'], 'female', $blocker);
            } elseif ($in['paternal_brothers'] > 0) {
                $this->residuary('paternal_brothers', __('Consanguine (paternal) brothers'), $in['paternal_brothers'], 'male', __('Residuary: no full brother or nearer agnate.'));
                $in['paternal_sisters'] > 0 && $this->residuary('paternal_sisters', __('Consanguine (paternal) sisters'), $in['paternal_sisters'], 'female', __('Residuary with the consanguine brother, taking half his share.'));
            } elseif ($femaleDesc && $in['full_sisters'] === 0) {
                $this->residuary('paternal_sisters', __('Consanguine (paternal) sisters'), $in['paternal_sisters'], 'female', __('Residuary together with the daughter(s) (asaba ma’a ghayrihi).'));
            } elseif ($in['full_sisters'] === 0) {
                $this->sharer('paternal_sisters', __('Consanguine (paternal) sisters'), $in['paternal_sisters'], 'female', $in['paternal_sisters'] === 1 ? Fraction::of(1, 2) : Fraction::of(2, 3), __('Take the full sisters’ share because there is no full sister (Quran 4:176).'));
            } elseif ($in['full_sisters'] === 1) {
                $this->sharer('paternal_sisters', __('Consanguine (paternal) sisters'), $in['paternal_sisters'], 'female', Fraction::of(1, 6), __('One-sixth to complete two-thirds with the single full sister.'));
            } else {
                $this->excluded('paternal_sisters', __('Consanguine (paternal) sisters'), $in['paternal_sisters'], 'female', __('Two full sisters'));
            }
        }

        // Remoter agnates: the first class present takes the residue, the rest are excluded by it.
        $higher = $this->firstResiduaryLabel();
        foreach ([
            'full_nephews' => __('Full brother’s sons'), 'paternal_nephews' => __('Consanguine brother’s sons'),
            'full_uncles' => __('Full paternal uncles'), 'paternal_uncles' => __('Consanguine paternal uncles'),
            'full_cousins' => __('Full paternal uncle’s sons'), 'paternal_cousins' => __('Consanguine paternal uncle’s sons'),
        ] as $key => $label) {
            if ($in[$key] === 0) {
                continue;
            }
            $blocker = $siblingBlocker ?? $higher;
            if ($blocker) {
                $this->excluded($key, $label, $in[$key], 'male', $blocker);
            } else {
                $this->residuary($key, $label, $in[$key], 'male', __('Residuary: the nearest male agnate present.'));
                $higher = $label;
            }
        }

        return $this->distribute($in, $spouseKey);
    }

    /**
     * Sons / daughters, and son's children: with section 4 MFLO a predeceased child's children
     * stand in for that child (one "deemed" son or daughter per branch).
     *
     * @param  array<string, mixed>  $in
     * @return array{0: int, 1: int, 2: int, 3: int}
     */
    private function descendants(array $in): array
    {
        $sons = $in['sons'];
        $daughters = $in['daughters'];
        $sonsSons = $sonsDaughters = 0;

        if ($in['apply_s4']) {
            $sons += count($in['predeceased_sons']);
            $daughters += count($in['predeceased_daughters']);
            $this->branches = ['sons' => $in['predeceased_sons'], 'daughters' => $in['predeceased_daughters']];
            if ($in['predeceased_sons'] || $in['predeceased_daughters']) {
                $this->notes[] = __('Section 4, Muslim Family Laws Ordinance, 1961 applied: each predeceased son or daughter is counted as if alive and that share passes to their children per stirpes, a grandson taking twice a granddaughter.');
                $this->warnings[] = ['tone' => 'info', 'text' => __('The Federal Shariat Court held section 4 MFLO repugnant to Islamic injunctions (Allah Rakha v. Federation of Pakistan, PLD 2000 FSC 1); the appeal before the Shariat Appellate Bench of the Supreme Court is pending, so the section continues to apply. Confirm its current status before relying on this result.')];
            }
        } else {
            foreach ($in['predeceased_sons'] as $branch) {
                $sonsSons += $branch['sons'];
                $sonsDaughters += $branch['daughters'];
            }
            if ($in['predeceased_daughters']) {
                $this->warnings[] = ['tone' => 'warning', 'text' => __('Without section 4 MFLO, children of a predeceased daughter are distant kindred (dhawu al-arham) and do not inherit while sharers or residuaries exist.')];
            }
        }

        return [$sons, $daughters, $sonsSons, $sonsDaughters];
    }

    /**
     * Residue, ʿAwl and Radd.
     *
     * @param  array<string, mixed>  $in
     */
    private function distribute(array $in, ?string $spouseKey): ?string
    {
        $fixed = Fraction::sum(array_map(fn ($h) => $h['fixed'], array_filter($this->heirs, fn ($h) => $h['fixed'] instanceof Fraction)));
        $residuaries = array_filter($this->heirs, fn ($h) => $h['residuary'] && $h['status'] !== 'excluded');
        $adjustment = null;
        $this->steps[] = ['label' => __('Total of fixed shares'), 'detail' => (string) $fixed];

        foreach ($this->heirs as $key => $h) {
            $this->heirs[$key]['share'] = $h['fixed'] ?? ($h['status'] === 'excluded' ? Fraction::zero() : null);
        }

        if ($fixed->compare(Fraction::one()) > 0) {
            $adjustment = 'awl';
            $this->steps[] = ['label' => __('ʿAwl (proportional reduction)'), 'detail' => __('Fixed shares add up to :total, more than the whole estate, so every fixed share is reduced in proportion (the base is raised from :from to :to).', ['total' => (string) $fixed, 'from' => $fixed->denominator, 'to' => $fixed->numerator])];
            foreach ($this->heirs as $key => $h) {
                if ($h['fixed'] instanceof Fraction) {
                    $this->heirs[$key]['share'] = $h['fixed']->div($fixed);
                }
            }
            foreach ($residuaries as $key => $h) {
                $this->heirs[$key]['share'] ??= Fraction::zero();
                $this->heirs[$key]['reason'] .= ' '.__('Nothing remains for residuaries after the fixed shares.');
            }

            return $adjustment;
        }

        $residue = Fraction::one()->sub($fixed);
        if ($residuaries) {
            $this->steps[] = ['label' => __('Residue'), 'detail' => __(':residue of the estate goes to the residuary heirs.', ['residue' => (string) $residue])];
            $weights = array_sum(array_map(fn ($h) => $h['count'] * ($h['gender'] === 'female' ? 1 : 2), $residuaries));
            foreach ($residuaries as $key => $h) {
                $part = $residue->mul($h['count'] * ($h['gender'] === 'female' ? 1 : 2))->div($weights);
                $this->heirs[$key]['share'] = ($this->heirs[$key]['fixed'] ?? Fraction::zero())->add($part);
                if ($residue->isZero()) {
                    $this->heirs[$key]['reason'] .= ' '.__('The fixed shares exhaust the estate, so nothing remains for this residuary (in the Hanafi school, full brothers do not share with uterine siblings).');
                }
            }

            return null;
        }

        if ($residue->isZero()) {
            return null;
        }

        // Radd: surplus returns to blood sharers in proportion to their shares, never to a spouse while one exists.
        $blood = array_filter($this->heirs, fn ($h, $key) => $h['fixed'] instanceof Fraction && $key !== $spouseKey, ARRAY_FILTER_USE_BOTH);
        if ($blood) {
            $adjustment = 'radd';
            $spouseShare = $spouseKey ? $this->heirs[$spouseKey]['fixed'] : Fraction::zero();
            $bloodTotal = Fraction::sum(array_map(fn ($h) => $h['fixed'], $blood));
            $pool = Fraction::one()->sub($spouseShare);
            foreach ($blood as $key => $h) {
                $this->heirs[$key]['share'] = $pool->mul($h['fixed'])->div($bloodTotal);
            }
            $this->steps[] = ['label' => __('Radd (return of surplus)'), 'detail' => __('The fixed shares leave :residue undistributed and there is no residuary, so it returns to the blood sharers in proportion to their shares. The spouse does not take part in the return.', ['residue' => (string) $residue])];

            return $adjustment;
        }

        if ($spouseKey !== null) {
            if ($in['other_relatives']) {
                $this->manualReview = true;
                $this->warnings[] = ['tone' => 'danger', 'text' => __('Only the spouse is a sharer and there are other relatives (distant kindred, dhawu al-arham, such as a daughter’s children or maternal relatives). They take the remainder after the spouse in a ranked order this calculator does not apply. Have the remainder worked out by a lawyer.')];
                $this->heirs['remainder'] = $this->row('remainder', __('Remainder (distant kindred — to be determined)'), 1, 'mixed', 'pending', null, __('To be determined under the rules for distant kindred.'));
                $this->heirs['remainder']['share'] = $residue;

                return null;
            }
            $adjustment = 'radd_spouse';
            $this->heirs[$spouseKey]['share'] = Fraction::one();
            $this->steps[] = ['label' => __('Return to spouse'), 'detail' => __('No other heir or relative exists, so the remainder is returned to the spouse (later Hanafi practice).')];
            $this->warnings[] = ['tone' => 'warning', 'text' => __('Return of the surplus to a spouse applies only when no relative at all survives. Confirm there are no distant kindred before relying on this.')];

            return $adjustment;
        }

        $this->manualReview = true;
        $this->warnings[] = ['tone' => 'danger', 'text' => $in['other_relatives']
            ? __('No sharer or residuary heir was entered. Distant kindred (dhawu al-arham) inherit in this case under detailed rules this calculator does not apply. Refer the estate to a lawyer.')
            : __('No heir was entered. With no heir or relative at all, the estate passes to the State. Check the family tree with a lawyer.')];

        return null;
    }

    /**
     * Jafari (Shia Ithna Ashari), first class only: spouse with parents and/or children
     * (grandchildren represent a predeceased child). No ʿAwl: a shortfall falls on daughters.
     *
     * @param  array<string, mixed>  $in
     */
    private function jafari(array $in): ?string
    {
        $branchesS = $in['predeceased_sons'];
        $branchesD = $in['predeceased_daughters'];
        $livingChildren = $in['sons'] + $in['daughters'] > 0;
        if (! $in['apply_s4'] && $livingChildren && ($branchesS || $branchesD)) {
            $this->notes[] = __('Grandchildren do not inherit with a living child under Jafari law; they have been left out.');
            $branchesS = $branchesD = [];
        }
        if (! $livingChildren && ($branchesS || $branchesD)) {
            $this->notes[] = __('Grandchildren take the share of their predeceased parent by representation (Jafari law).');
        }
        $sons = $in['sons'] + count($branchesS);
        $daughters = $in['daughters'] + count($branchesD);
        $this->branches = ['sons' => $branchesS, 'daughters' => $branchesD];
        $children = $sons + $daughters > 0;
        $spouseKey = $in['husband'] ? 'husband' : ($in['wives'] > 0 ? 'wives' : null);
        $classOne = $children || $in['father'] || $in['mother'];

        $this->notes[] = __('Jafari (Shia Ithna Ashari) rules applied. This calculator supports the first class of heirs only: spouse, parents and children (with grandchildren representing a predeceased child).');
        if ($in['husband']) {
            $this->sharer('husband', __('Husband'), 1, 'male', $children ? Fraction::of(1, 4) : Fraction::of(1, 2), $children ? __('One-quarter because the deceased left children (Quran 4:12).') : __('One-half because the deceased left no children (Quran 4:12).'));
        }
        if ($in['wives'] > 0) {
            $this->sharer('wives', $in['wives'] > 1 ? __('Wives') : __('Wife'), $in['wives'], 'female', $children ? Fraction::of(1, 8) : Fraction::of(1, 4), $children ? __('One-eighth because the deceased left children (Quran 4:12).') : __('One-quarter because the deceased left no children (Quran 4:12).'));
            $this->warnings[] = ['tone' => 'warning', 'text' => __('Under Jafari law a wife does not inherit from land itself, only from movable property and the value of buildings and trees. The wife’s share below is worked on the whole estate; enter only the eligible property, or have it reviewed.')];
            $this->manualReview = true;
        }

        $others = $in['paternal_grandfather'] || $in['paternal_grandmother'] || $in['maternal_grandmother'] || $in['full_brothers'] + $in['full_sisters'] + $in['paternal_brothers'] + $in['paternal_sisters'] + $in['maternal_brothers'] + $in['maternal_sisters'] + $in['full_nephews'] + $in['paternal_nephews'] + $in['full_uncles'] + $in['paternal_uncles'] + $in['full_cousins'] + $in['paternal_cousins'] > 0;
        if (! $classOne) {
            $this->manualReview = true;
            $this->warnings[] = ['tone' => 'danger', 'text' => __('There are no parents or children. Under Jafari law the estate then passes to the second class (grandparents, brothers and sisters and their children) or third class (uncles and aunts). This calculator does not apply those rules; refer the estate to a lawyer.')];
            if ($spouseKey) {
                $this->heirs['remainder'] = $this->row('remainder', __('Remainder (second or third class — to be determined)'), 1, 'mixed', 'pending', null, __('To be determined by a lawyer.'));
                $this->heirs['remainder']['share'] = Fraction::one()->sub($this->heirs[$spouseKey]['fixed']);
                $this->heirs[$spouseKey]['share'] = $this->heirs[$spouseKey]['fixed'];
            }

            return null;
        }
        if ($others) {
            $this->notes[] = __('Grandparents, brothers, sisters, uncles and their descendants are excluded by the first class (parents and children) under Jafari law.');
        }

        // Mother reduced (and her share of the return blocked) by brothers when the father is alive.
        $hajibBrothers = $in['father'] && (($in['full_brothers'] + $in['paternal_brothers']) * 2 + $in['full_sisters'] + $in['paternal_sisters']) >= 4;
        $spouse = $spouseKey ? $this->heirs[$spouseKey]['fixed'] : Fraction::zero();

        if ($children) {
            foreach (['father' => __('Father'), 'mother' => __('Mother')] as $key => $label) {
                if ($in[$key]) {
                    $this->sharer($key, $label, 1, $key === 'father' ? 'male' : 'female', Fraction::of(1, 6), __('One-sixth because the deceased left children (Quran 4:11).'));
                }
            }
            if ($sons > 0) {
                $this->residuary('sons', $sons > 1 ? __('Sons') : __('Son'), $sons, 'male', __('The children take what remains, a son twice a daughter (Quran 4:11).'));
                $daughters > 0 && $this->residuary('daughters', $daughters > 1 ? __('Daughters') : __('Daughter'), $daughters, 'female', __('With the son: each daughter takes half a son’s share (Quran 4:11).'));
                $fixed = Fraction::sum(array_map(fn ($h) => $h['fixed'], array_filter($this->heirs, fn ($h) => $h['fixed'] instanceof Fraction)));
                foreach ($this->heirs as $key => $h) {
                    $this->heirs[$key]['share'] = $h['fixed'];
                }
                $residue = Fraction::one()->sub($fixed);
                $weights = $sons * 2 + $daughters;
                $this->heirs['sons']['share'] = $residue->mul($sons * 2)->div($weights);
                if ($daughters > 0) {
                    $this->heirs['daughters']['share'] = $residue->mul($daughters)->div($weights);
                }
                $this->steps[] = ['label' => __('Residue'), 'detail' => __(':residue of the estate goes to the children.', ['residue' => (string) $residue])];

                return null;
            }

            $this->sharer('daughters', $daughters > 1 ? __('Daughters') : __('Daughter'), $daughters, 'female', $daughters === 1 ? Fraction::of(1, 2) : Fraction::of(2, 3), $daughters === 1 ? __('One-half: a single daughter with no son (Quran 4:11).') : __('Two-thirds: two or more daughters with no son (Quran 4:11).'));
            foreach ($this->heirs as $key => $h) {
                $this->heirs[$key]['share'] = $h['fixed'];
            }
            $fixed = Fraction::sum(array_map(fn ($h) => $h['fixed'], $this->heirs));
            if ($fixed->compare(Fraction::one()) > 0) {
                $this->heirs['daughters']['share'] = Fraction::one()->sub($spouse)->sub(Fraction::sum(array_map(fn ($k) => $in[$k] ? Fraction::of(1, 6) : Fraction::zero(), ['father', 'mother'])));
                $this->heirs['daughters']['reason'] .= ' '.__('Jafari law has no ʿAwl: the shortfall falls on the daughters, who take what remains.');
                $this->steps[] = ['label' => __('Shortfall'), 'detail' => __('Fixed shares exceed the estate; the daughters take the remainder (no ʿAwl in Jafari law).')];

                return 'shortfall';
            }
            $surplus = Fraction::one()->sub($fixed);
            if ($surplus->isPositive()) {
                $participants = array_filter(['daughters' => true, 'father' => $in['father'], 'mother' => $in['mother'] && ! $hajibBrothers]);
                $base = Fraction::sum(array_map(fn ($k) => $this->heirs[$k]['fixed'], array_keys($participants)));
                foreach (array_keys($participants) as $k) {
                    $this->heirs[$k]['share'] = $this->heirs[$k]['fixed']->add($surplus->mul($this->heirs[$k]['fixed'])->div($base));
                }
                $this->steps[] = ['label' => __('Radd (return of surplus)'), 'detail' => __(':residue returns to the daughters and parents in proportion to their shares (not to the spouse).', ['residue' => (string) $surplus])];
                if ($in['mother'] && $hajibBrothers) {
                    $this->notes[] = __('The mother does not share in the return because the deceased left brothers (with the father alive).');
                }

                return 'radd';
            }

            return null;
        }

        // Parents only (with or without spouse)
        $remainder = Fraction::one()->sub($spouse);
        if ($in['mother']) {
            $motherShare = $hajibBrothers ? Fraction::of(1, 6) : Fraction::of(1, 3);
            $this->sharer('mother', __('Mother'), 1, 'female', $motherShare, $hajibBrothers ? __('One-sixth because the deceased left brothers and the father is alive.') : __('One-third because the deceased left no children (Quran 4:11).'));
        }
        if ($in['father']) {
            $this->residuary('father', __('Father'), 1, 'male', __('Takes what remains after the spouse and the mother.'));
        }
        foreach ($this->heirs as $key => $h) {
            $this->heirs[$key]['share'] = $h['fixed'];
        }
        if ($in['father']) {
            $this->heirs['father']['share'] = $remainder->sub($in['mother'] ? $this->heirs['mother']['fixed'] : Fraction::zero());
        } else {
            $this->heirs['mother']['share'] = $remainder;
            $this->heirs['mother']['reason'] .= ' '.__('As the only parent she also takes the remainder by return (radd).');

            return 'radd';
        }

        return null;
    }

    private function firstResiduaryLabel(): ?string
    {
        foreach ($this->heirs as $h) {
            if ($h['residuary'] && $h['status'] !== 'excluded') {
                return $h['label'];
            }
        }

        return null;
    }

    private function sharer(string $key, string $label, int $count, string $gender, Fraction $fixed, string $reason, bool $residuary = false): void
    {
        $this->heirs[$key] = $this->row($key, $label, $count, $gender, $residuary ? 'sharer_residuary' : 'sharer', $fixed, $reason, $residuary);
    }

    private function residuary(string $key, string $label, int $count, string $gender, string $reason): void
    {
        $this->heirs[$key] = $this->row($key, $label, $count, $gender, 'residuary', null, $reason, true);
    }

    private function excluded(string $key, string $label, int $count, string $gender, string $by): void
    {
        $this->heirs[$key] = $this->row($key, $label, $count, $gender, 'excluded', null, __('Excluded (mahjub) by: :by.', ['by' => $by]));
        $this->heirs[$key]['excluded_by'] = $by;
    }

    /** @return array<string, mixed> */
    private function row(string $key, string $label, int $count, string $gender, string $status, ?Fraction $fixed, string $reason, bool $residuary = false): array
    {
        return ['key' => $key, 'label' => $label, 'count' => $count, 'gender' => $gender, 'status' => $status, 'fixed' => $fixed, 'residuary' => $residuary, 'share' => null, 'reason' => $reason, 'excluded_by' => null];
    }
}
