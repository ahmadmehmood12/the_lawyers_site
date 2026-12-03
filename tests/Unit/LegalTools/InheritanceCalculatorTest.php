<?php

namespace Tests\Unit\LegalTools;

use App\Services\LegalTools\Inheritance\InheritanceCalculator;
use Tests\TestCase;

/** Textbook Faraid cases for the Hanafi and Jafari engine (docs/Modules/Legal-Tools.md#inheritance). */
class InheritanceCalculatorTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{result: array<string, mixed>, shares: array<string, string>}
     */
    private function distribute(array $input): array
    {
        $result = app(InheritanceCalculator::class)->calculate($input + ['estate_value' => 1200]);
        $shares = [];
        foreach ($result['heirs'] as $heir) {
            $shares[$heir['key']] = $heir['share'] ? $heir['share']->numerator.'/'.$heir['share']->denominator : $heir['status'];
        }

        return ['result' => $result, 'shares' => $shares];
    }

    public function test_wife_parents_son_and_daughters_take_quranic_shares_and_residue(): void
    {
        ['result' => $result, 'shares' => $shares] = $this->distribute(['deceased_gender' => 'male', 'wives' => 1, 'sons' => 1, 'daughters' => 2, 'father' => true, 'mother' => true]);

        $this->assertSame('ok', $result['status']);
        $this->assertSame('1/8', $shares['wives']);
        $this->assertSame('1/6', $shares['father']);
        $this->assertSame('1/6', $shares['mother']);
        // Residue 13/24 split 2:1:1 between one son and two daughters.
        $this->assertSame('13/48', $shares['sons']);
        $this->assertSame('13/48', $shares['daughters']);
        $this->assertNull($result['adjustment']);
    }

    public function test_awl_reduces_every_share_proportionally_when_fixed_shares_exceed_the_estate(): void
    {
        ['result' => $result, 'shares' => $shares] = $this->distribute(['deceased_gender' => 'female', 'husband' => true, 'full_sisters' => 2, 'mother' => true]);

        // 1/2 + 2/3 + 1/6 = 8/6, so the base rises from 6 to 8.
        $this->assertSame('awl', $result['adjustment']);
        $this->assertSame('3/8', $shares['husband']);
        $this->assertSame('1/2', $shares['full_sisters']);
        $this->assertSame('1/8', $shares['mother']);
    }

    public function test_radd_returns_the_surplus_to_blood_sharers_only(): void
    {
        ['result' => $result, 'shares' => $shares] = $this->distribute(['deceased_gender' => 'male', 'daughters' => 1, 'mother' => true]);
        $this->assertSame('radd', $result['adjustment']);
        $this->assertSame('3/4', $shares['daughters']);
        $this->assertSame('1/4', $shares['mother']);

        ['shares' => $withWife] = $this->distribute(['deceased_gender' => 'male', 'wives' => 1, 'daughters' => 1]);
        $this->assertSame('1/8', $withWife['wives'], 'The spouse never shares in the return while a blood sharer remains.');
        $this->assertSame('7/8', $withWife['daughters']);
    }

    public function test_umariyyatan_gives_the_mother_a_third_of_the_remainder(): void
    {
        ['shares' => $shares] = $this->distribute(['deceased_gender' => 'female', 'husband' => true, 'father' => true, 'mother' => true]);

        $this->assertSame('1/2', $shares['husband']);
        $this->assertSame('1/6', $shares['mother']);
        $this->assertSame('1/3', $shares['father']);
    }

    public function test_a_son_excludes_brothers(): void
    {
        ['result' => $result, 'shares' => $shares] = $this->distribute(['deceased_gender' => 'male', 'sons' => 1, 'full_brothers' => 2, 'father' => true]);

        $this->assertSame('1/6', $shares['father']);
        $this->assertSame('5/6', $shares['sons']);
        $this->assertSame('0/1', $shares['full_brothers']);
        $excluded = collect($result['heirs'])->firstWhere('key', 'full_brothers');
        $this->assertSame('excluded', $excluded['status']);
    }

    public function test_section_4_mflo_gives_orphaned_grandchildren_their_parents_share(): void
    {
        ['result' => $result] = $this->distribute(['deceased_gender' => 'male', 'sons' => 1, 'predeceased_sons' => [['sons' => 1, 'daughters' => 0]]]);
        $sons = collect($result['heirs'])->firstWhere('key', 'sons');
        $this->assertSame(2, $sons['count'], 'The predeceased son is counted as if alive.');
        $this->assertSame([['sons' => 1, 'daughters' => 0]], $result['branches']['sons']);

        ['shares' => $without] = $this->distribute(['deceased_gender' => 'male', 'sons' => 1, 'apply_s4' => false, 'predeceased_sons' => [['sons' => 1, 'daughters' => 0]]]);
        $this->assertSame('1/1', $without['sons']);
        $this->assertSame('0/1', $without['sons_sons'], 'Without s. 4 a son excludes the son’s son.');
    }

    public function test_estate_deductions_cap_bequests_at_one_third(): void
    {
        ['result' => $result] = $this->distribute(['deceased_gender' => 'male', 'estate_value' => 1000, 'funeral_expenses' => 50, 'debts' => 150, 'bequests' => 500, 'sons' => 1]);

        $this->assertEquals(800, $result['estate']['net']);
        $this->assertEquals(266.67, $result['estate']['bequest_valid']);
        $this->assertEquals(533.33, $result['estate']['distributable']);
    }

    public function test_jafari_first_class_shares_and_manual_review_beyond_it(): void
    {
        ['result' => $result, 'shares' => $shares] = $this->distribute(['school' => 'jafari', 'deceased_gender' => 'male', 'wives' => 1, 'sons' => 1, 'daughters' => 1, 'mother' => true]);
        $this->assertSame('1/8', $shares['wives']);
        $this->assertSame('1/6', $shares['mother']);
        $this->assertSame('17/36', $shares['sons']);
        $this->assertSame('17/72', $shares['daughters']);
        $this->assertSame('manual_review', $result['status'], 'A wife’s exclusion from land under Jafari law needs review.');

        ['result' => $siblings] = $this->distribute(['school' => 'jafari', 'deceased_gender' => 'male', 'full_brothers' => 2]);
        $this->assertSame('manual_review', $siblings['status']);
        $this->assertSame([], $siblings['heirs'], 'Second-class heirs get no figures.');
    }
}
