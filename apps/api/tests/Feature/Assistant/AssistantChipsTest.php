<?php

namespace Tests\Feature\Assistant;

use App\Models\Tenant;
use App\Support\Assistant\AssistantChipBuilder;
use App\Support\Assistant\ToolContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsCostedFormulas;
use Tests\Concerns\GrantsAssistantConsent;
use Tests\fakes\anthropic\FakeMessagesClient;
use Tests\TestCase;

/**
 * S-08: the number chips of the panel are read from the tool results of the turn (value as the tool returned it, unit, confidence, source, link) and never
 * from the model's text. Fixture of the endpoint tests: material A 60 % at 10 (source INV-2026-0042, L1) and B 40 % at 25 EGP/kg cost 16 EGP per kg.
 */
class AssistantChipsTest extends TestCase
{
    use BuildsCostedFormulas, GrantsAssistantConsent, RefreshDatabase;

    private FakeMessagesClient $model;

    protected function setUp(): void
    {
        parent::setUp();

        $this->model = FakeMessagesClient::bind($this->app);
        $this->runUnderConsentSession();
        $this->consentTo();
        Http::preventStrayRequests();
    }

    private function versionId(): string
    {
        return $this->costedProduct(Tenant::factory()->create()->id)->versions()->firstOrFail()->id;
    }

    public function test_a_costed_formula_gives_the_total_and_one_chip_per_material_with_unit_confidence_source_and_link(): void
    {
        $this->model->callTool('calculate_formula', ['formulaVersionId' => $this->versionId()])->replyText('تكلفة الكيلو 16 جنيه.');

        $response = $this->postJson('/api/assistant/ask', ['question' => 'كام تكلفة التركيبة دي؟'])->assertOk();

        $chips = $response->json('chips');
        $this->assertSame(['formula_cost', 'material_price', 'material_price'], array_column($chips, 'label'));
        $this->assertSame(['16', 'EGP'], [$chips[0]['value'], $chips[0]['unit']]);
        // 60 % x 10 EGP/kg: the line's price as the tool gave it, from the invoice at L1.
        $this->assertSame(['Material A', '10', 'EGP/kg', 'L1_coa_batch', 'INV-2026-0042'], [$chips[1]['subject'], $chips[1]['value'], $chips[1]['unit'], $chips[1]['confidence'], $chips[1]['source']]);
        $this->assertStringStartsWith('/materials/', $chips[1]['href']);
        $this->assertFalse($chips[1]['draft']);
        $this->assertSame([['name' => 'calculate_formula', 'status' => 'ok']], $response->json('calls'));
    }

    public function test_every_chip_figure_is_a_figure_of_a_tool_result_never_of_the_models_text(): void
    {
        $this->model->callTool('calculate_formula', ['formulaVersionId' => $this->versionId()])->replyText('تكلفة الكيلو 16 جنيه.');

        $response = $this->postJson('/api/assistant/ask', ['question' => 'كام التكلفة؟'])->assertOk();

        $toolResult = $this->model->lastToolResults()[0]['content'];
        foreach ($response->json('chips') as $chip) {
            $this->assertStringContainsString('"'.$chip['value'].'"', $toolResult, 'chip '.$chip['label'].' must be a figure the tool returned');
        }
    }

    public function test_a_reply_with_a_number_the_tools_did_not_give_falls_back_but_the_engines_chips_stay(): void
    {
        $this->model->callTool('calculate_formula', ['formulaVersionId' => $this->versionId()]);
        foreach (range(1, 3) as $ignored) {
            $this->model->replyText('تكلفة الكيلو 17 جنيه.');
        }

        $response = $this->postJson('/api/assistant/ask', ['question' => 'كام التكلفة؟'])->assertOk();

        $response->assertJson(['status' => 'fallback']);
        $this->assertStringNotContainsString('17', $response->json('reply'));
        $this->assertSame('16', $response->json('chips.0.value'), 'the engine figure is still shown, as a chip');
    }

    public function test_a_tool_that_reports_missing_data_has_a_missing_call_and_no_chip_for_the_gap(): void
    {
        $this->model->callTool('calculate_formula', ['formulaVersionId' => '00000000-0000-4000-8000-000000000000'])->replyText('التركيبة دي مش موجودة.');

        $response = $this->postJson('/api/assistant/ask', ['question' => 'كام التكلفة؟'])->assertOk();

        $this->assertSame([], $response->json('chips'));
        $this->assertSame([['name' => 'calculate_formula', 'status' => 'missing']], $response->json('calls'));
    }

    public function test_a_tool_that_is_refused_is_an_error_call(): void
    {
        $this->runUnderConsentSession('no-consent');
        $this->model->callTool('calculate_formula', ['formulaVersionId' => '00000000-0000-4000-8000-000000000000'])->replyText('محتاج موافقتك.');

        $response = $this->postJson('/api/assistant/ask', ['question' => 'كام التكلفة؟'])->assertOk();

        $this->assertSame([['name' => 'calculate_formula', 'status' => 'error']], $response->json('calls'));
        $this->assertSame([], $response->json('chips'));
    }

    public function test_a_figure_the_tool_left_empty_has_no_chip_and_a_precision_is_kept_as_returned(): void
    {
        $context = new ToolContext;
        $context->record('toolu_1', 'landed_cost', ['ok' => false, 'data' => ['shipment' => ['shipmentId' => '0192e1c4-0000-7000-8000-000000000001', 'lines' => [
            ['material' => 'Glycerin USP', 'deliveredUnitCostEgpPerKg' => '66.50', 'confidence' => 'L2_supplier_tds'],
            ['material' => 'SLES 70', 'deliveredUnitCostEgpPerKg' => null, 'confidence' => 'L2_supplier_tds'],
        ]]], 'missing' => [], 'warnings' => []]);

        $chips = app(AssistantChipBuilder::class)->build($context);

        $this->assertCount(1, $chips);
        $this->assertSame(['delivered_cost', 'Glycerin USP', '66.50', 'EGP/kg', 'L2_supplier_tds', '/shipments/0192e1c4-0000-7000-8000-000000000001'], [$chips[0]['label'], $chips[0]['subject'], $chips[0]['value'], $chips[0]['unit'], $chips[0]['confidence'], $chips[0]['href']]);
    }

    public function test_a_unit_template_with_a_missing_part_drops_the_unit_and_a_draft_reading_is_marked_draft(): void
    {
        $context = new ToolContext;
        $context->record('toolu_1', 'get_material', ['ok' => true, 'data' => ['materials' => [['id' => '0192e1c4-0000-7000-8000-000000000002', 'name' => 'Glycerin', 'prices' => [['amount' => '25', 'currency' => 'EGP', 'perUnit' => null, 'confidence' => 'L7_estimate', 'source' => 'Typed']]]]], 'missing' => [], 'warnings' => []]);

        $chips = app(AssistantChipBuilder::class)->build($context);

        $this->assertSame(['25', null, 'L7_estimate', true], [$chips[0]['value'], $chips[0]['unit'], $chips[0]['confidence'], $chips[0]['draft']]);
    }

    public function test_a_draft_reading_gives_a_link_chip_at_l7_and_never_a_figure(): void
    {
        $context = new ToolContext;
        $context->record('toolu_1', 'extract_shipping_document', ['ok' => true, 'data' => ['extractionId' => '0192e1c4-0000-7000-8000-000000000003', 'lines' => [['unitPrice' => ['value' => '1.15']]]], 'missing' => [], 'warnings' => []]);

        $chips = app(AssistantChipBuilder::class)->build($context);

        $this->assertCount(1, $chips);
        $this->assertSame(['shipping_draft', null, 'L7_estimate', true, '/shipping-documents/0192e1c4-0000-7000-8000-000000000003'], [$chips[0]['label'], $chips[0]['value'], $chips[0]['confidence'], $chips[0]['draft'], $chips[0]['href']]);
    }

    public function test_the_number_of_chips_is_capped(): void
    {
        config(['assistant_chips.max_chips' => 2]);
        $context = new ToolContext;
        $context->record('toolu_1', 'convert_units', ['ok' => true, 'data' => ['value' => '1', 'unit' => 'L'], 'missing' => [], 'warnings' => []]);
        $context->record('toolu_2', 'convert_units', ['ok' => true, 'data' => ['value' => '2', 'unit' => 'L'], 'missing' => [], 'warnings' => []]);
        $context->record('toolu_3', 'convert_units', ['ok' => true, 'data' => ['value' => '3', 'unit' => 'L'], 'missing' => [], 'warnings' => []]);

        $this->assertCount(2, app(AssistantChipBuilder::class)->build($context));
    }
}
