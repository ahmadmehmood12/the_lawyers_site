<?php

namespace Tests\Feature\Workspace;

use App\Enums\OrgRole;
use App\Models\LegalRule;
use App\Models\SavedCalculation;
use App\Services\Access\CurrentOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Legal Tools calculators, saved calculations and the mobile API bridge (docs/Modules/Legal-Tools.md). */
class LegalToolsTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, mixed> */
    private array $interest = ['principal' => 100000, 'rate' => 10, 'start_date' => '2026-01-01', 'end_date' => '2026-07-01', 'method' => 'simple', 'day_count' => '365'];

    public function test_lawyer_opens_the_legal_tools_pages(): void
    {
        $lawyer = $this->lawyer();

        $this->actingAs($lawyer)->get(route('legal-tools.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Workspace/LegalTools/Index')
            ->has('tools', 12)
            ->has('categories'));
        $this->actingAs($lawyer)->get(route('legal-tools.show', 'inheritance'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Workspace/LegalTools/Tool')
            ->where('tool.key', 'inheritance')
            ->has('tool.fields'));
        $this->actingAs($lawyer)->get(route('legal-tools.dictionary'))->assertOk();
        $this->actingAs($lawyer)->get(route('legal-tools.library'))->assertOk();
        $this->actingAs($lawyer)->get(route('legal-tools.show', 'no-such-tool'))->assertNotFound();
    }

    public function test_calculation_runs_on_the_server(): void
    {
        $this->actingAs($this->lawyer())
            ->postJson(route('legal-tools.calculate', 'legal-interest'), ['inputs' => $this->interest])
            ->assertOk()
            ->assertJsonPath('result.status', 'ok')
            ->assertJsonPath('result.headline.value', 4958.9)
            ->assertJsonPath('inputs.principal', 100000);
    }

    public function test_inheritance_calculation_applies_section_4_and_explains_each_heir(): void
    {
        $response = $this->actingAs($this->lawyer())->postJson(route('legal-tools.calculate', 'inheritance'), ['inputs' => [
            'school' => 'hanafi', 'deceased_gender' => 'male', 'estate_value' => 600, 'sons' => 1, 'apply_s4' => true,
            'predeceased_sons' => [['sons' => 1, 'daughters' => 0]],
        ]])->assertOk();

        $rows = collect($response->json('result.tables.0.rows'));
        $this->assertEquals([300, 300], $rows->pluck('total')->all());
        $this->assertNotEmpty($response->json('result.explanations'));
        $this->assertNotEmpty($response->json('result.disclaimer'));
    }

    public function test_validation_errors_are_keyed_by_input(): void
    {
        $this->actingAs($this->lawyer())
            ->postJson(route('legal-tools.calculate', 'inheritance'), ['inputs' => ['school' => 'hanafi']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['inputs.deceased_gender', 'inputs.estate_value']);
    }

    public function test_court_fee_needs_manual_verification_without_a_published_rule(): void
    {
        $lawyer = $this->lawyer();
        $inputs = ['jurisdiction' => 'punjab', 'court_type' => 'civil_court', 'case_category' => 'civil_suit', 'valuation' => 500000];

        $this->actingAs($lawyer)->postJson(route('legal-tools.calculate', 'court-fee'), ['inputs' => $inputs])
            ->assertOk()
            ->assertJsonPath('result.status', 'no_rule')
            ->assertJsonPath('result.headline.format', 'text');

        $rule = LegalRule::query()->create([
            'kind' => 'court_fee', 'jurisdiction' => 'punjab', 'code' => 'test-civil-suit', 'name' => 'Suit for money (test)', 'category' => 'civil_suit', 'court_type' => 'civil_court',
            'config' => ['type' => 'slabs', 'slabs' => [['from' => 0, 'to' => 100000, 'base' => 1000], ['from' => 100000, 'to' => null, 'base' => 5000, 'rate' => 2]]],
            'legal_provision' => 'Court Fees Act, 1870, Schedule I', 'effective_from' => '2020-01-01', 'status' => 'published',
        ]);

        $this->actingAs($lawyer)->postJson(route('legal-tools.calculate', 'court-fee'), ['inputs' => $inputs + ['rule_id' => (string) $rule->id]])
            ->assertOk()
            ->assertJsonPath('result.status', 'ok')
            ->assertJsonPath('result.headline.value', 13000)
            ->assertJsonPath('result.rules.0.id', $rule->id);
    }

    public function test_saved_calculation_is_encrypted_and_can_be_updated_duplicated_and_deleted(): void
    {
        $lawyer = $this->lawyer();

        $this->actingAs($lawyer)->post(route('legal-tools.calculations.store'), ['tool' => 'legal-interest', 'title' => 'Recovery claim', 'reference' => 'Client X v. Y', 'inputs' => $this->interest])
            ->assertRedirect();
        $calculation = SavedCalculation::query()->sole();
        $this->assertSame($lawyer->id, $calculation->user_id);
        $this->assertSame(100000.0, (float) $calculation->inputs['principal']);
        $raw = DB::table('saved_calculations')->where('id', $calculation->id)->first();
        $this->assertStringNotContainsString('Client X', $raw->reference);
        $this->assertStringNotContainsString('100000', $raw->inputs);

        $this->actingAs($lawyer)->get(route('legal-tools.calculations.show', $calculation))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Workspace/LegalTools/Calculation')
            ->where('calculation.title', 'Recovery claim')
            ->where('calculation.result.status', 'ok'));

        $this->actingAs($lawyer)->put(route('legal-tools.calculations.update', $calculation), ['title' => 'Recovery claim (revised)', 'inputs' => ['principal' => 200000] + $this->interest])
            ->assertRedirect(route('legal-tools.calculations.show', $calculation));
        $this->assertEquals(9917.81, $calculation->fresh()->result['headline']['value']);

        $this->actingAs($lawyer)->post(route('legal-tools.calculations.duplicate', $calculation))->assertRedirect();
        $this->assertSame(2, SavedCalculation::query()->count());

        $this->actingAs($lawyer)->get(route('legal-tools.calculations.pdf', $calculation))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($lawyer)->delete(route('legal-tools.calculations.destroy', $calculation))->assertRedirect();
        $this->assertModelMissing($calculation);
    }

    public function test_saved_calculations_are_private_to_their_owner(): void
    {
        $owner = $this->lawyer();
        $organization = $this->org($owner);
        $colleague = $this->member($organization, OrgRole::SeniorAdvocate);
        $outsider = $this->lawyer();

        $this->actingAs($owner)->post(route('legal-tools.calculations.store'), ['tool' => 'legal-interest', 'title' => 'Private', 'inputs' => $this->interest]);
        $calculation = SavedCalculation::query()->sole();

        foreach ([$colleague, $outsider] as $user) {
            // Each user is a fresh request in real life; the workspace resolver is per request.
            app()->forgetInstance(CurrentOrganization::class);
            $this->actingAs($user)->get(route('legal-tools.calculations.show', $calculation))->assertNotFound();
            $this->actingAs($user)->get(route('legal-tools.calculations.pdf', $calculation))->assertNotFound();
            $this->actingAs($user)->delete(route('legal-tools.calculations.destroy', $calculation))->assertNotFound();
            $this->actingAs($user)->get(route('legal-tools.show', ['tool' => 'legal-interest', 'calculation' => $calculation->id]))->assertNotFound();
        }
        app()->forgetInstance(CurrentOrganization::class);
        $this->actingAs($colleague)->get(route('legal-tools.calculations.index'))->assertInertia(fn (AssertableInertia $page) => $page->has('calculations.data', 0));
        $this->assertModelExists($calculation);
    }

    public function test_members_without_the_permission_cannot_use_legal_tools(): void
    {
        $receptionist = $this->member($this->org($this->lawyer()), OrgRole::Receptionist);

        $this->actingAs($receptionist)->get(route('legal-tools.index'))->assertForbidden();
        $this->actingAs($receptionist)->postJson(route('legal-tools.calculate', 'legal-interest'), ['inputs' => $this->interest])->assertForbidden();
    }

    public function test_mobile_api_runs_the_same_actions(): void
    {
        $token = $this->lawyer()->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson(route('api.v1.web.legal-tools.index'))
            ->assertOk()
            ->assertJsonPath('status', 'Success')
            ->assertJsonCount(12, 'data.tools');

        $this->withToken($token)->postJson(route('api.v1.web.legal-tools.calculate', 'legal-interest'), ['inputs' => $this->interest])
            ->assertOk()
            ->assertJsonPath('data.result.headline.value', 4958.9);

        $this->withToken($token)->postJson(route('api.v1.web.legal-tools.calculations.store'), ['tool' => 'legal-interest', 'title' => 'From the app', 'inputs' => $this->interest])
            ->assertOk()
            ->assertJsonPath('data.route', 'legal-tools.calculations.show');

        $this->withToken($token)->postJson(route('api.v1.web.legal-tools.calculate', 'inheritance'), ['inputs' => []])
            ->assertUnprocessable()
            ->assertJsonPath('status', 'Failed');
    }
}
