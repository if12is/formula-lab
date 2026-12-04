<?php

namespace Tests\Feature\Shipping;

use App\Enums\Assistant\AssistantDataCategory;
use App\Enums\Assistant\AssistantRequestStatus;
use App\Exceptions\Domain\AssistantException;
use App\Models\Shipment;
use App\Models\TradeMaterial;
use App\Services\Assistant\AssistantService;
use App\Services\Shipping\ShippingDocumentService;
use App\Support\Assistant\AssistantToolRegistry;
use App\Support\Assistant\ToolContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsShippingDocumentFixtures;
use Tests\TestCase;

/** P-12: the extract_shipping_document tool reports the draft as an UNCONFIRMED reading; the number guard still holds the reply to what the tool said. */
class ShippingDocumentAssistantToolTest extends TestCase
{
    use BuildsShippingDocumentFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpShippingDocuments();
    }

    /** @return array{ok: bool, data: array<string, mixed>, missing: list<array<string, mixed>>, warnings: list<string>} */
    private function tool(array $input): array
    {
        return app(AssistantToolRegistry::class)->get('extract_shipping_document')($input, new ToolContext);
    }

    public function test_it_is_registered_and_declares_the_supplier_document_category(): void
    {
        $tool = app(AssistantToolRegistry::class)->get('extract_shipping_document');

        $this->assertSame([AssistantDataCategory::SupplierDocument], $tool->dataCategories([]));
        $this->assertStringContainsString('UNCONFIRMED', $tool->description());
        $this->assertContains('extract_shipping_document', array_column(app(AssistantToolRegistry::class)->definitions(), 'name'));
    }

    public function test_a_draft_is_reported_as_l7_with_quotes_and_the_warning(): void
    {
        $extraction = $this->readInvoice();

        $answer = $this->tool(['extractionId' => $extraction->id]);

        $this->assertTrue($answer['ok']);
        $this->assertFalse($answer['data']['confirmed']);
        $this->assertSame('L7_estimate', $answer['data']['confidence']);
        $this->assertSame(['ship_docs.draft_unconfirmed'], $answer['warnings']);
        $this->assertSame('1.15', $answer['data']['lines'][0]['unitPrice']['value']);
        $this->assertSame('Glycerin USP                2000     kg     1.15', $answer['data']['lines'][0]['unitPrice']['quote']);
        $this->assertSame([], $answer['missing']);
    }

    public function test_what_the_document_did_not_give_is_missing_never_zero(): void
    {
        $answer = $this->invoiceAnswer();
        $answer['lines'][0]['unitPrice'] = $this->read(null, null);
        $extraction = $this->readInvoice($answer);

        $result = $this->tool(['extractionId' => $extraction->id]);

        $this->assertNull($result['data']['lines'][0]['unitPrice']['value']);
        $this->assertSame([['property' => 'lines.1.unitPrice', 'reason' => 'ship_docs.issue.not_read']], $result['missing']);
    }

    public function test_an_unknown_extraction_is_missing_and_a_bad_input_is_refused(): void
    {
        $this->assertSame('ship_docs.not_found', $this->tool(['extractionId' => fake()->uuid()])['missing'][0]['reason']);
        $this->assertThrowsException(AssistantException::class, fn () => $this->tool(['extractionId' => 'x']));
        $this->assertThrowsException(AssistantException::class, fn () => $this->tool(['extractionId' => fake()->uuid(), 'confirm' => true]), 'confirm');
    }

    public function test_the_tool_never_writes_and_a_draft_creates_no_shipment(): void
    {
        $extraction = $this->readInvoice();
        $events = $extraction->events()->count();

        $this->tool(['extractionId' => $extraction->id]);

        $this->assertSame($events, $extraction->events()->count());
        $this->assertSame(0, Shipment::query()->count());
    }

    public function test_after_confirmation_the_draft_is_reported_as_confirmed_without_the_warning(): void
    {
        $extraction = $this->readInvoice();
        $glycerin = TradeMaterial::factory()->create();
        app(ShippingDocumentService::class)->confirm(
            $extraction,
            ['reference' => 'INV-2026-0457', 'supplier_name' => null, 'supplier_ref' => null, 'shipment_date' => '2026-11-15', 'currency' => 'USD', 'confidence' => 'L2_supplier_tds'],
            [['index' => 1, 'decision' => 'accept', 'trade_material_id' => $glycerin->id, 'quantity' => '2000', 'unit' => 'kg', 'unit_price' => '1.15'], ['index' => 2, 'decision' => 'reject']],
            [['index' => 1, 'decision' => 'reject'], ['index' => 2, 'decision' => 'reject']],
            null,
        );

        $answer = $this->tool(['extractionId' => $extraction->id]);

        $this->assertTrue($answer['data']['confirmed']);
        $this->assertSame([], $answer['warnings']);
        $this->assertSame([], $answer['missing']);
    }

    public function test_without_the_consent_of_its_category_the_tool_is_refused_before_it_runs(): void
    {
        $extraction = $this->readInvoice();
        $this->runUnderConsentSession('no-document-consent');
        $this->consentTo([AssistantDataCategory::SupplierCertificate, AssistantDataCategory::FormulaCost, AssistantDataCategory::FormulaComposition]);

        $this->model->callTool('extract_shipping_document', ['extractionId' => $extraction->id])->replyText('محتاج موافقتك الأول.');
        app(AssistantService::class)->ask('إيه اللي في الفاتورة؟', consentKey: $this->consentKey);

        $toolResult = $this->model->lastToolResults()[0];
        $this->assertTrue($toolResult['is_error']);
        $this->assertStringNotContainsString('INV-2026-0457', $toolResult['content']);
    }

    public function test_a_chat_reply_may_quote_a_draft_figure_only_as_the_tool_gave_it_and_never_a_total_the_model_worked_out(): void
    {
        $extraction = $this->readInvoice();
        $assistant = app(AssistantService::class);

        $this->model->callTool('extract_shipping_document', ['extractionId' => $extraction->id])->replyText('سعر الكيلو المقروء 1.15 USD وهي مسودة غير مؤكدة (L7).');
        $ok = $assistant->ask('إيه اللي اتقرا من الفاتورة؟', consentKey: $this->consentKey);
        $this->assertSame(AssistantRequestStatus::Answered, $ok['reply']->status);

        // 2000 x 1.15 = 2300 is the model's own arithmetic: 2300 is in no tool result, so the guard rejects it and the safe fallback is returned.
        $this->model->callTool('extract_shipping_document', ['extractionId' => $extraction->id]);
        foreach (range(1, 3) as $ignored) {
            $this->model->replyText('إجمالي الفاتورة 2300 USD.');
        }
        $bad = $assistant->ask('كام إجمالي الفاتورة؟', consentKey: $this->consentKey);
        $this->assertSame(AssistantRequestStatus::Fallback, $bad['reply']->status);
        $this->assertStringNotContainsString('2300', $bad['reply']->text);
    }
}
