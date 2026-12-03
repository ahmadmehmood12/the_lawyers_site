<?php

namespace App\Services\LegalTools\Tools;

/**
 * Child custody considerations worksheet. Custody is NOT decided by an age formula: the welfare of
 * the minor is the paramount consideration (Guardians and Wards Act, 1890, ss. 17 and 25). The
 * Hanafi rules of hizanat are a starting point the court may depart from for the child's welfare.
 * This tool lists the considerations the facts raise; it never predicts an outcome.
 */
class CustodyTool extends LegalTool
{
    public function key(): string
    {
        return 'custody-guide';
    }

    public function category(): string
    {
        return 'family';
    }

    public function name(): string
    {
        return __('Child custody guide');
    }

    public function description(): string
    {
        return __('Lists the welfare considerations, hizanat principles and Guardians and Wards Act provisions raised by the facts of a custody matter.');
    }

    public function icon(): string
    {
        return 'baby';
    }

    public function guide(): ?string
    {
        return 'child-custody';
    }

    public function disclaimer(): string
    {
        return __('Guidance only. Custody is decided by the Guardian Judge on the welfare of the minor in each case; there is no automatic age-based rule and this worksheet does not predict an outcome.');
    }

    public function fields(): array
    {
        return [
            $this->field('integer', 'age', __('Child’s age (years)'), ['required' => true, 'min' => 0, 'max' => 18, 'section' => __('Child'), 'width' => 'half']),
            $this->field('segmented', 'gender', __('Child’s gender'), ['options' => $this->options(['male' => __('Boy'), 'female' => __('Girl')]), 'default' => 'male', 'required' => true, 'section' => __('Child'), 'width' => 'half']),
            $this->field('select', 'current_custody', __('Child now lives with'), ['options' => $this->options(['mother' => __('Mother'), 'father' => __('Father'), 'grandparents' => __('Grandparents / relatives'), 'other' => __('Someone else')]), 'default' => 'mother', 'section' => __('Child'), 'width' => 'half']),
            $this->field('select', 'applicant', __('Who is applying?'), ['options' => $this->options(['mother' => __('Mother'), 'father' => __('Father'), 'relative' => __('Other relative')]), 'default' => 'mother', 'section' => __('Child'), 'width' => 'half']),
            $this->field('checkboxes', 'mother_factors', __('Mother’s circumstances'), ['section' => __('Circumstances'), 'options' => $this->options([
                'remarried_stranger' => __('Has remarried a man not related to the child within prohibited degrees'),
                'remarried_relative' => __('Has remarried a close relative of the child'),
                'working' => __('Works outside the home'),
                'health' => __('Serious illness affecting care'),
                'conduct' => __('Allegations about her conduct or care'),
                'abroad' => __('Lives / plans to live abroad'),
            ])]),
            $this->field('checkboxes', 'father_factors', __('Father’s circumstances'), ['section' => __('Circumstances'), 'options' => $this->options([
                'remarried' => __('Has remarried (stepmother in the home)'),
                'not_maintaining' => __('Has not paid maintenance'),
                'violence' => __('History of violence or abuse'),
                'health' => __('Serious illness affecting care'),
                'abroad' => __('Lives / plans to live abroad'),
                'means' => __('Has better financial means'),
            ])]),
            $this->field('checkboxes', 'child_factors', __('About the child'), ['section' => __('Circumstances'), 'options' => $this->options([
                'preference' => __('Old enough to state an intelligent preference'),
                'siblings' => __('Has siblings living with one parent'),
                'schooling' => __('Settled in school / environment'),
                'special_needs' => __('Has special health or educational needs'),
                'long_separation' => __('Has lived apart from the applicant for a long time'),
            ])]),
        ];
    }

    public function calculate(array $input): array
    {
        $result = $this->result()->status('ok');
        $age = (int) $input['age'];
        $boy = $input['gender'] === 'male';
        $mother = $input['mother_factors'] ?? [];
        $father = $input['father_factors'] ?? [];
        $child = $input['child_factors'] ?? [];

        $result->headline(__('Paramount consideration'), __('Welfare of the minor'), 'text', __(':age-year-old :gender', ['age' => $age, 'gender' => $boy ? __('boy') : __('girl')]));

        // Hizanat starting point
        $result->explain(__('Hizanat (right of custody) under Hanafi law'), $boy
            ? __('The mother is ordinarily entitled to custody (hizanat) of a son until he is 7 years old. This child is :age, so the starting point :position. It is only a starting point: the court may depart from it for the child’s welfare.', ['age' => $age, 'position' => $age < 7 ? __('favours the mother') : __('has passed the mother’s ordinary period')])
            : __('The mother is ordinarily entitled to custody (hizanat) of a daughter until she attains puberty. It is only a starting point: the court may depart from it for the child’s welfare.'));
        $result->explain(__('Father as natural guardian'), __('The father is the natural guardian of the person and property of the minor even while the mother has custody, and remains liable to maintain the child. Custody (who the child lives with) and guardianship are different questions.'));
        $result->explain(__('Welfare of the minor (s. 17, Guardians and Wards Act, 1890)'), __('The court considers the age, sex and religion of the minor, the character and capacity of the proposed guardian, nearness of kin, the wishes of a deceased parent, existing or previous relations with the minor, and the minor’s own preference if old enough to form an intelligent one.'));

        $for = [];
        $against = [];
        if (in_array('remarried_stranger', $mother, true)) {
            $against[] = __('Mother’s remarriage to a man not within the prohibited degrees to the child ordinarily ends her right of hizanat under Hanafi law — but courts still decide on welfare and have kept children with such mothers where that served the child.');
        }
        if (in_array('remarried_relative', $mother, true)) {
            $for[] = __('Remarriage to a close relative of the child does not, by itself, end the mother’s right of hizanat.');
        }
        in_array('working', $mother, true) && $for[] = __('A mother working outside the home is not, by itself, a ground to deny custody; the arrangements for the child’s care are what matter.');
        in_array('conduct', $mother, true) && $against[] = __('Allegations about conduct must be proved and must bear on the child’s welfare to affect custody.');
        in_array('remarried', $father, true) && $against[] = __('A stepmother in the father’s home is a factor courts weigh, particularly for young children.');
        in_array('not_maintaining', $father, true) && $against[] = __('Failure to maintain the child weighs against the father’s claim to custody.');
        in_array('violence', $father, true) && $against[] = __('A history of violence or abuse weighs heavily against custody and may restrict visitation.');
        in_array('means', $father, true) && $for[] = __('Better financial means alone do not decide custody; the father can be ordered to pay maintenance to whoever has custody.');
        foreach (['health' => __('Serious illness of a parent is relevant to the extent it affects the child’s care.'), 'abroad' => __('A parent living or moving abroad raises the question of removal from the jurisdiction (s. 26, Guardians and Wards Act) and of visitation.')] as $k => $text) {
            if (in_array($k, $mother, true) || in_array($k, $father, true)) {
                $for[] = $text;
            }
        }
        if (in_array('preference', $child, true) || $age >= 9) {
            $for[] = __('The child’s own preference, if old enough to form an intelligent one, is considered (s. 17(3)) — usually by the judge meeting the child — but it is not decisive.');
        }
        in_array('siblings', $child, true) && $for[] = __('Courts generally prefer not to separate siblings.');
        in_array('schooling', $child, true) && $for[] = __('Stability in schooling and surroundings is a recognised welfare consideration.');
        in_array('special_needs', $child, true) && $for[] = __('The ability of each parent to meet special health or educational needs is directly relevant to welfare.');
        in_array('long_separation', $child, true) && $against[] = __('Long separation from the applicant may affect the child’s attachment; courts may order gradual visitation first.');

        $for && $result->table(__('Considerations the facts raise'), [['key' => 'point', 'label' => __('Point')]], array_map(fn ($p) => ['point' => $p], $for));
        $against && $result->table(__('Factors that may weigh against a claim'), [['key' => 'point', 'label' => __('Point')]], array_map(fn ($p) => ['point' => $p], $against));

        $result->explain(__('Visitation'), __('The parent without custody is ordinarily allowed visitation (meetings) with the child; the Guardian Judge fixes the schedule, including on holidays.'));
        $result->explain(__('Procedure'), __('Custody and guardianship are decided by the Guardian Judge (Family Court) on a petition under s. 25 (custody) or s. 7 (appointment of guardian) of the Guardians and Wards Act, 1890; interim custody and visitation can be sought while the case is pending.'));
        $result->warn(__('Custody is not an automatic age-based formula. The welfare of the minor is the paramount consideration and every case is decided on its own facts.'), 'info');
        $result->reference(__('Guardians and Wards Act, 1890, ss. 7, 12, 17, 25, 26'), __('Appointment of guardian, interim orders, welfare considerations, custody, removal from jurisdiction'));
        $result->reference(__('Family Courts Act, 1964, Schedule'), __('Custody of children and visitation are within the Family Court’s jurisdiction'));

        return $result->toArray();
    }
}
