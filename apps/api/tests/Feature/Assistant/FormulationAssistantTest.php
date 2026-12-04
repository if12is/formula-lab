<?php

namespace Tests\Feature\Assistant;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Enums\ProductTier;
use App\Models\Formula;
use App\Models\FormulaVersion;
use App\Models\TierProfile;
use App\Support\Assistant\AssistantToolRegistry;
use App\Support\Assistant\ToolContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTierMaterials;
use Tests\Concerns\GrantsAssistantConsent;
use Tests\fakes\anthropic\FakeMessagesClient;
use Tests\TestCase;

/**
 * P-07: "I want an economy shampoo at 72.6 pounds a pack" becomes a validated request, an optimizer run and an explained draft.
 * Hand case (TEST-FIXTURE margins, tax off): shelf 72.6 / 1.1 retailer / 1.1 wholesaler / 1.2 factory = 50 per pack; less 5 packaging = 45 of formula
 * per pack; a 2 kg fill makes 22.5 EGP/kg the most the formula may cost. The cheapest formula (80 % water + 20 % surfactant, active >= 10 %) costs 20.8.
 * Shelf 50 gives 50 / 1.452 = 34.4352... less 5 = 29.4352..., over 2 kg = 14.7176..., which is below 20.8, so there is no solution.
 */
class FormulationAssistantTest extends TestCase
{
    use BuildsTierMaterials, GrantsAssistantConsent, RefreshDatabase;

    private const ASK = 'عايز شامبو اقتصادي سعره 72.6 جنيه للعبوة وزنها 2 كجم، الهامش على التكلفة، هامش المصنع 20 والتاجر 10 والبقال 10، التوزيع 0 والتغليف 5، كود المنتج SH-1';

    private Formula $formula;

    private FakeMessagesClient $model;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tierMaterials();
        $this->model = FakeMessagesClient::bind($this->app);
        $this->formula = Formula::factory()->create(['tenant_id' => app(EnsureDefaultTenantAction::class)()->getKey(), 'code' => 'SH-1', 'product_type' => 'shampoo', 'tier' => ProductTier::Economy, 'tax_mode' => 'disabled']);
        $this->runUnderConsentSession();
        $this->consentTo();
    }

    private function profile(): TierProfile
    {
        return TierProfile::factory()->create([
            'tenant_id' => $this->formula->tenant_id, 'product_type' => 'shampoo', 'tier' => ProductTier::Economy, 'source_id' => $this->source->id,
            'profile' => [
                'targetRetailPrice' => ['per' => 'kg', 'value' => null],
                'constraints' => [
                    'totalActiveMinPct' => '10', 'totalActiveMaxPct' => null, 'maxCostEGPperKg' => null,
                    'functionBounds' => [], 'requiredMaterials' => [], 'forbiddenMaterials' => [], 'materialBounds' => [], 'measuredRequirements' => [],
                ],
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<string>  $texts
     * @return array{ok: bool, data: array<string, mixed>, missing: list<array<string, mixed>>, warnings: list<string>}
     */
    private function runTool(string $tool, array $input, ToolContext $context): array
    {
        $answer = app(AssistantToolRegistry::class)->get($tool)($input, $context);
        $context->record('t'.$context->count(), $tool, $answer);

        return $answer;
    }

    /** @return array<string, mixed> What the model would send for the full request of ASK. */
    private function fullIntent(string $price = '72.6'): array
    {
        return [
            'productFamily' => 'shampoo', 'tier' => 'economy', 'targetPriceEGP' => $price, 'targetPricePer' => 'unit', 'packFillKg' => '2', 'marginBasis' => 'markup_on_cost',
            'factoryMarginPct' => '20', 'wholesalerMarginPct' => '10', 'retailerMarginPct' => '10', 'distributionCostPerUnit' => '0', 'nonFormulaCostPerUnit' => '5', 'formulaCode' => 'SH-1',
            'quotes' => ['productFamily' => 'شامبو', 'tier' => 'اقتصادي', 'targetPrice' => '72.6 جنيه للعبوة', 'marginBasis' => 'على التكلفة', 'formulaCode' => 'SH-1'],
        ];
    }

    private function context(string ...$texts): ToolContext
    {
        return new ToolContext(null, $texts === [] ? [self::ASK] : $texts);
    }

    public function test_a_fully_stated_request_becomes_a_validated_intent_with_nothing_missing(): void
    {
        $this->profile();

        $answer = $this->runTool('extract_formulation_intent', $this->fullIntent(), $this->context());

        $this->assertTrue($answer['ok'], json_encode($answer));
        $this->assertSame('shampoo', $answer['data']['intent']['productFamily']);
        $this->assertSame('economy', $answer['data']['intent']['tier']);
        $this->assertSame(['priceEGP' => '72.6', 'per' => 'unit', 'packFillKg' => '2'], $answer['data']['intent']['target']);
        $this->assertSame($this->formula->id, $answer['data']['intent']['formulaId']);
        $this->assertSame('20', $answer['data']['intent']['reverse']['factory_margin_pct']);
        $this->assertTrue($answer['data']['profile']['defined']);
    }

    public function test_a_request_with_only_the_family_and_a_price_asks_for_the_rest_and_guesses_nothing(): void
    {
        $answer = $this->runTool('extract_formulation_intent', [
            'productFamily' => 'shampoo', 'tier' => 'economy', 'targetPriceEGP' => '35', 'targetPricePer' => 'unit',
            'quotes' => ['productFamily' => 'شامبو', 'tier' => 'اقتصادي', 'targetPrice' => '35 جنيه'],
        ], $this->context('عايز شامبو اقتصادي بـ 35 جنيه'));

        $this->assertFalse($answer['ok']);
        $this->assertContains(['property' => 'targetPricePer', 'reason' => 'intent.not_stated'], $answer['missing'], 'a price with no unit never becomes per-pack by itself');
        $this->assertSame(['productFamily' => 'shampoo', 'tier' => 'economy'], array_intersect_key($answer['data']['intent'], ['productFamily' => 1, 'tier' => 1]));
        $this->assertArrayNotHasKey('target', $answer['data']['intent']);
    }

    public function test_a_tier_the_person_never_wrote_is_refused_however_likely_and_asked_for(): void
    {
        $answer = $this->runTool('extract_formulation_intent', [
            'productFamily' => 'shampoo', 'tier' => 'economy', 'quotes' => ['productFamily' => 'شامبو', 'tier' => 'رخيص'],
        ], $this->context('عايز شامبو رخيص'));

        $this->assertContains(['property' => 'tier', 'reason' => 'intent.not_stated'], $answer['missing']);
        $this->assertArrayNotHasKey('tier', $answer['data']['intent']);
    }

    public function test_a_quote_that_is_not_in_what_the_person_typed_is_refused(): void
    {
        $answer = $this->runTool('extract_formulation_intent', [
            'productFamily' => 'shampoo', 'tier' => 'premium', 'quotes' => ['productFamily' => 'شامبو', 'tier' => 'فاخر جدا'],
        ], $this->context('عايز شامبو اقتصادي'));

        $this->assertContains(['property' => 'tier', 'reason' => 'intent.not_stated'], $answer['missing']);
    }

    public function test_a_stated_family_and_tier_without_a_saved_tier_profile_is_missing_the_profile(): void
    {
        $answer = $this->runTool('extract_formulation_intent', $this->fullIntent(), $this->context());

        $this->assertFalse($answer['ok']);
        $this->assertContains(['property' => 'tier_profile', 'reason' => 'optimizer.profile_not_defined'], $answer['missing']);
        $this->assertFalse($answer['data']['profile']['defined']);
    }

    public function test_an_unknown_product_code_is_reported_not_invented(): void
    {
        $this->profile();
        $input = $this->fullIntent();
        $input['formulaCode'] = 'NOPE-9';
        $input['quotes']['formulaCode'] = 'NOPE-9';

        $answer = $this->runTool('extract_formulation_intent', $input, $this->context(self::ASK.' NOPE-9'));

        $this->assertContains(['property' => 'formulaCode', 'reason' => 'formula.not_found'], $answer['missing']);
    }

    public function test_the_optimizer_refuses_to_run_without_a_validated_request(): void
    {
        $this->profile();

        $answer = $this->runTool('optimize_tier', ['productType' => 'shampoo', 'tier' => 'economy'], $this->context());

        $this->assertSame([['property' => 'intent', 'reason' => 'intent.not_confirmed']], $answer['missing']);
    }

    public function test_the_optimizer_refuses_a_tier_other_than_the_one_the_person_stated(): void
    {
        $this->profile();
        $context = $this->context();
        $this->runTool('extract_formulation_intent', $this->fullIntent(), $context);

        $answer = $this->runTool('optimize_tier', ['productType' => 'shampoo', 'tier' => 'premium'], $context);

        $this->assertSame([['property' => 'intent', 'reason' => 'intent.differs_from_request']], $answer['missing']);
    }

    public function test_hand_case_the_target_price_is_walked_back_by_the_engine_and_the_cheapest_formula_fits(): void
    {
        $this->profile();
        $context = $this->context();
        $this->runTool('extract_formulation_intent', $this->fullIntent(), $context);

        $answer = $this->runTool('optimize_tier', ['productType' => 'shampoo', 'tier' => 'economy', 'qsMaterialId' => $this->water->id], $context);

        $this->assertTrue($answer['ok'], json_encode($answer));
        $this->assertSame('optimal', $answer['data']['status']);
        $this->assertSame('20.8', $answer['data']['costPerKg']);
        $this->assertSame(['Water' => '80.000', 'Surfactant' => '20.000'], array_column($answer['data']['formula'], 'percentWW', 'material'));
        $this->assertSame('L2_supplier_tds', $answer['data']['formula'][0]['confidence']);
        $this->assertStringStartsWith('22.5', $answer['data']['reversePricing']['maxFormulaCostPerKg']);
        $this->assertSame($this->formula->id, $answer['data']['draftProposal']['formulaId']);
        $this->assertSame(['pack', '72.6'], [$answer['data']['draftProposal']['targetPer'], $answer['data']['draftProposal']['targetValue']]);
    }

    public function test_hand_case_a_target_price_that_leaves_less_than_the_cheapest_formula_costs_is_infeasible_and_proposes_nothing(): void
    {
        $this->profile();
        $context = $this->context(str_replace('72.6', '50', self::ASK));
        $input = $this->fullIntent('50');
        $input['quotes']['targetPrice'] = '50 جنيه للعبوة';
        $this->runTool('extract_formulation_intent', $input, $context);

        $answer = $this->runTool('optimize_tier', ['productType' => 'shampoo', 'tier' => 'economy', 'qsMaterialId' => $this->water->id], $context);

        $this->assertFalse($answer['ok']);
        $this->assertSame('infeasible', $answer['data']['status']);
        $this->assertNull($answer['data']['draftProposal']);
        $this->assertStringStartsWith('14.7176', $answer['data']['reversePricing']['maxFormulaCostPerKg']);
        $this->assertSame([], $answer['data']['formula']);
    }

    public function test_a_request_never_changes_the_saved_tier_profile(): void
    {
        $this->profile();
        $context = $this->context();
        $this->runTool('extract_formulation_intent', $this->fullIntent(), $context);
        $this->runTool('optimize_tier', ['productType' => 'shampoo', 'tier' => 'economy', 'qsMaterialId' => $this->water->id], $context);

        $this->assertNull(TierProfile::query()->sole()->profile['targetRetailPrice']['value']);
    }

    public function test_saving_the_proposal_after_confirmation_makes_a_draft_with_the_optimizers_provenance(): void
    {
        $this->profile();
        $context = $this->context();
        $this->runTool('extract_formulation_intent', $this->fullIntent(), $context);
        $proposal = $this->runTool('optimize_tier', ['productType' => 'shampoo', 'tier' => 'economy', 'qsMaterialId' => $this->water->id], $context)['data']['draftProposal'];
        $this->assertSame(0, FormulaVersion::query()->count(), 'nothing is saved before the person confirms');

        $this->postJson('/tiers/versions', [
            'formula_id' => $proposal['formulaId'], 'tier' => $proposal['tier'], 'qs_material_id' => $proposal['qsMaterialId'],
            'target_per' => $proposal['targetPer'], 'target_value' => $proposal['targetValue'], 'reverse' => $proposal['reverse'],
        ])->assertCreated()->assertJsonPath('status', 'draft');

        $version = FormulaVersion::query()->sole();
        $this->assertSame('20.8', $version->provenance->cost_per_kg);
        $this->assertSame('72.6', $version->provenance->optimizer_inputs['profile']['targetRetailPrice']['value']);
        $this->assertSame('pack', $version->provenance->optimizer_inputs['profile']['targetRetailPrice']['per']);
    }

    public function test_a_full_turn_through_the_fake_provider_passes_the_guard_and_returns_the_proposal(): void
    {
        $this->profile();
        $this->model->callTool('extract_formulation_intent', $this->fullIntent())
            ->callTool('optimize_tier', ['productType' => 'shampoo', 'tier' => 'economy', 'qsMaterialId' => $this->water->id])
            ->replyText('طلعت تركيبة تكلفتها 20.8 جنيه للكيلو، وأقصى تكلفة مسموحة 22.5 للكيلو. القرار ليك في الحفظ.');

        $response = $this->postJson('/api/assistant/ask', ['question' => self::ASK, 'history' => []])->assertOk()->assertJson(['status' => 'answered']);

        $this->assertSame(['extract_formulation_intent', 'optimize_tier'], $response->json('tools'));
        $this->assertSame('SH-1', $response->json('proposals.0.formulaCode'));
        $this->assertSame(0, FormulaVersion::query()->count(), 'the assistant saved nothing');
    }

    public function test_a_number_the_model_invents_in_the_explanation_never_reaches_the_person(): void
    {
        $this->profile();
        $this->model->callTool('extract_formulation_intent', $this->fullIntent())
            ->callTool('optimize_tier', ['productType' => 'shampoo', 'tier' => 'economy', 'qsMaterialId' => $this->water->id])
            ->replyText('التكلفة 17.3 جنيه للكيلو.')
            ->replyText('التكلفة 17.3 جنيه للكيلو.')
            ->replyText('التكلفة 17.3 جنيه للكيلو.');

        $response = $this->postJson('/api/assistant/ask', ['question' => self::ASK, 'history' => []])->assertOk();

        $this->assertSame('fallback', $response->json('status'));
        $this->assertStringNotContainsString('17.3', $response->json('reply'));
    }

    public function test_a_price_the_person_did_not_type_is_refused_before_the_tool_runs_and_nothing_is_optimized(): void
    {
        $this->profile();
        $input = $this->fullIntent('35');
        $this->model->callTool('extract_formulation_intent', $input)->replyText('محتاج أعرف السعر بالظبط.');

        $response = $this->postJson('/api/assistant/ask', ['question' => 'عايز شامبو اقتصادي', 'history' => []])->assertOk();

        $this->assertTrue($this->model->lastToolResults()[0]['is_error']);
        $this->assertSame([], $response->json('proposals'));
    }
}
