<?php

namespace Tests\Unit\LegalTools;

use App\Services\LegalTools\RuleFormula;
use Tests\TestCase;

/** Court fee and transfer charge formulas stored on rules (fixed, percentage, slabs, manual). */
class RuleFormulaTest extends TestCase
{
    private function evaluate(array $config, float $value, array $context = []): array
    {
        return app(RuleFormula::class)->evaluate($config, $value, $context);
    }

    public function test_fixed_and_percentage_fees(): void
    {
        $this->assertSame(500.0, $this->evaluate(['type' => 'fixed', 'amount' => 500], 0)['amount']);
        $this->assertSame(37500.0, $this->evaluate(['type' => 'percentage', 'rate' => 7.5], 500000)['amount']);
    }

    public function test_percentage_uses_the_rate_for_the_tax_status(): void
    {
        $config = ['type' => 'percentage', 'filer_rate' => 3, 'non_filer_rate' => 6];

        $this->assertSame(30000.0, $this->evaluate($config, 1000000, ['status' => 'filer'])['amount']);
        $this->assertSame(60000.0, $this->evaluate($config, 1000000, ['status' => 'non_filer'])['amount']);
        $this->assertSame(60000.0, $this->evaluate($config, 1000000, ['status' => 'late_filer'])['amount'], 'Late filers fall back to the non-filer rate.');
    }

    public function test_slabs_add_a_rate_on_the_excess_and_per_step_amounts(): void
    {
        $config = ['type' => 'slabs', 'slabs' => [
            ['from' => 0, 'to' => 100000, 'base' => 1000, 'rate' => null],
            ['from' => 100000, 'to' => null, 'base' => 5000, 'rate' => 2],
        ]];
        $this->assertSame(1000.0, $this->evaluate($config, 50000)['amount']);
        $this->assertSame(13000.0, $this->evaluate($config, 500000)['amount']);

        $steps = ['type' => 'slabs', 'slabs' => [['from' => 0, 'to' => null, 'base' => 100, 'per' => 1000, 'per_amount' => 10]]];
        $this->assertSame(130.0, $this->evaluate($steps, 2500)['amount'], 'Every 1,000 or part of it adds Rs 10.');
    }

    public function test_minimum_maximum_and_rounding(): void
    {
        $this->assertSame(200.0, $this->evaluate(['type' => 'percentage', 'rate' => 1, 'min' => 200], 1000)['amount']);
        $capped = $this->evaluate(['type' => 'percentage', 'rate' => 10, 'max' => 15000], 1000000);
        $this->assertSame(15000.0, $capped['amount']);
        $this->assertNotNull($capped['limit']);
        $this->assertSame(11.0, $this->evaluate(['type' => 'percentage', 'rate' => 1, 'rounding' => 'ceil'], 1001)['amount']);
        $this->assertSame(10.01, $this->evaluate(['type' => 'percentage', 'rate' => 1, 'rounding' => 'none'], 1001)['amount']);
    }

    public function test_incomplete_formulas_never_produce_a_figure(): void
    {
        $cases = [
            ['type' => 'fixed'],
            ['type' => 'percentage'],
            ['type' => 'slabs', 'slabs' => [['from' => 0, 'to' => 1000, 'base' => 10]]],
            ['type' => 'slabs', 'slabs' => [['from' => 0, 'to' => null, 'base' => null, 'rate' => null]]],
            ['type' => 'manual'],
            [],
        ];
        foreach ($cases as $config) {
            $result = $this->evaluate($config, 5000);
            $this->assertFalse($result['complete'], json_encode($config));
            $this->assertNull($result['amount']);
            $this->assertNotSame('', $result['formula']);
        }
    }
}
