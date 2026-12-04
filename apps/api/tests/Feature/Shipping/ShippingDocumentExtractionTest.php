<?php

namespace Tests\Feature\Shipping;

use App\Enums\Assistant\AssistantDataCategory;
use App\Enums\Assistant\AssistantRequestStatus;
use App\Enums\Shipping\ShippingDocumentStatus;
use App\Exceptions\Domain\AssistantException;
use App\Exceptions\Domain\ImmutableRecordException;
use App\Exceptions\Domain\ShippingDocumentException;
use App\Models\AssistantDisclosure;
use App\Models\AssistantRequest;
use App\Models\Shipment;
use App\Models\ShipmentCharge;
use App\Models\ShipmentLine;
use App\Models\ShippingDocumentExtraction;
use App\Services\Shipping\ShippingDocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsShippingDocumentFixtures;
use Tests\TestCase;

/**
 * P-12: the model reads a supplier invoice or bill of lading (a scripted fake, no network) and the server checks what it returned. Until a person
 * confirms, nothing is a shipment. Figures are the fixture invoice's (invented), not data of a real supplier.
 */
class ShippingDocumentExtractionTest extends TestCase
{
    use BuildsShippingDocumentFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpShippingDocuments();
        Http::preventStrayRequests();
    }

    public function test_an_upload_stores_the_file_has_the_model_read_it_and_saves_only_a_draft(): void
    {
        $this->model->callTool('report_shipping_document', $this->invoiceAnswer());

        $response = $this->post(route('shipping-documents.store'), ['file' => $this->pdf()]);

        $extraction = ShippingDocumentExtraction::query()->firstOrFail();
        $response->assertRedirect(route('shipping-documents.show', $extraction));
        $this->assertSame(ShippingDocumentStatus::Extracted, $extraction->status());
        $this->assertSame('verified', $extraction->text_check);
        $this->assertSame([], $extraction->missing);

        Storage::disk('local')->assertExists($extraction->file_path);
        $this->assertSame(hash('sha256', Storage::disk('local')->get($extraction->file_path)), $extraction->file_sha256);

        $draft = $extraction->draft;
        $this->assertSame('INV-2026-0457', $draft['header']['reference']['value']);
        $this->assertSame('2026-11-15', $draft['header']['shipmentDate']['value']);
        $this->assertSame('USD', $draft['header']['currency']['value']);
        $this->assertSame(['Glycerin USP', '2000', 'kg', '1.15'], [$draft['lines'][0]['material']['value'], $draft['lines'][0]['quantity']['value'], $draft['lines'][0]['unit']['value'], $draft['lines'][0]['unitPrice']['value']]);
        $this->assertSame(['SLES 70', '1000', '0.98'], [$draft['lines'][1]['material']['value'], $draft['lines'][1]['quantity']['value'], $draft['lines'][1]['unitPrice']['value']]);
        $this->assertSame(['freight', '450.00', 'USD'], [$draft['charges'][0]['type']['value'], $draft['charges'][0]['amount']['value'], $draft['charges'][0]['currency']['value']]);
        $this->assertSame('Freight                     USD 450.00', $draft['charges'][0]['amount']['quote']);
        // packages was not printed: empty, never zero.
        $this->assertNull($draft['lines'][0]['packages']['value']);

        // The AI never writes confirmed data: no shipment, line or charge exists.
        $this->assertSame([0, 0, 0], [Shipment::query()->count(), ShipmentLine::query()->count(), ShipmentCharge::query()->count()]);
    }

    public function test_the_forced_tool_the_strict_schema_and_the_document_go_to_the_provider_like_the_coa_reading(): void
    {
        $this->readInvoice();

        $payload = $this->model->payloads[0];
        $this->assertSame(['type' => 'tool', 'name' => 'report_shipping_document'], $payload['tool_choice']);
        $this->assertTrue($payload['tools'][0]['strict']);
        $this->assertSame('document', $payload['messages'][0]['content'][0]['type']);
        $this->assertSame(['documentKind', 'header', 'lines', 'charges'], $payload['tools'][0]['input_schema']['required']);
        // No place for a total, a converted price or a landed cost in the schema.
        $this->assertSame(['material', 'quantity', 'unit', 'unitPrice', 'packages'], array_keys($payload['tools'][0]['input_schema']['properties']['lines']['items']['properties']));
        $this->assertStringContainsString('freight', $payload['system'][0]['text']);
    }

    public function test_a_bill_of_lading_has_no_unit_price_so_it_is_missing_not_zero(): void
    {
        $this->documentText = "BILL OF LADING\nB/L No: BL-778812\nGlycerin USP                2000 kg        100\nOcean freight prepaid       USD 450.00\n";
        $row = 'Glycerin USP                2000 kg        100';
        $extraction = $this->readInvoice([
            'documentKind' => 'bill_of_lading',
            'header' => [
                'reference' => $this->read('BL-778812', 'B/L No: BL-778812'),
                'supplierName' => $this->read(null, null),
                'shipmentDate' => $this->read(null, null),
                'currency' => $this->read(null, null),
            ],
            'lines' => [['material' => $this->read('Glycerin USP', $row), 'quantity' => $this->read('2000', $row), 'unit' => $this->read('kg', $row), 'unitPrice' => $this->read(null, null), 'packages' => $this->read('100', $row)]],
            'charges' => [['type' => $this->read('freight', 'Ocean freight prepaid       USD 450.00'), 'amount' => $this->read('450.00', 'Ocean freight prepaid       USD 450.00'), 'currency' => $this->read('USD', 'Ocean freight prepaid       USD 450.00')]],
        ]);

        $draft = $extraction->draft;
        $this->assertSame('bill_of_lading', $extraction->document_kind->value);
        $this->assertNull($draft['lines'][0]['unitPrice']['value']);
        $this->assertSame('100', $draft['lines'][0]['packages']['value']);
        $this->assertEqualsCanonicalizing([
            ['property' => 'header.supplierName', 'reason' => 'ship_docs.issue.not_read'],
            ['property' => 'header.shipmentDate', 'reason' => 'ship_docs.issue.not_read'],
            ['property' => 'header.currency', 'reason' => 'ship_docs.issue.not_read'],
            ['property' => 'lines.1.unitPrice', 'reason' => 'ship_docs.issue.not_read'],
        ], $extraction->missing);
    }

    public function test_a_value_without_a_quote_or_with_a_quote_that_is_not_in_the_document_is_emptied(): void
    {
        $answer = $this->invoiceAnswer();
        $answer['lines'][0]['unitPrice'] = $this->read('1.15', null);
        $answer['lines'][1]['quantity'] = $this->read('1000', 'SLES 70 1000 kg 0.99 (made up line)');
        $extraction = $this->readInvoice($answer);

        $draft = $extraction->draft;
        $this->assertNull($draft['lines'][0]['unitPrice']['value']);
        $this->assertSame('1.15', $draft['lines'][0]['unitPrice']['asPrinted'], 'what the model said is kept for the reviewer');
        $this->assertSame(['no_quote'], $draft['lines'][0]['unitPrice']['issues']);
        $this->assertNull($draft['lines'][1]['quantity']['value']);
        $this->assertSame(['quote_not_in_document'], $draft['lines'][1]['quantity']['issues']);
        $this->assertSame('low', $draft['lines'][1]['quantity']['readingConfidence']);
        $this->assertEqualsCanonicalizing([
            ['property' => 'lines.1.unitPrice', 'reason' => 'ship_docs.issue.no_quote'],
            ['property' => 'lines.2.quantity', 'reason' => 'ship_docs.issue.quote_not_in_document'],
        ], $extraction->missing);
    }

    public function test_a_number_that_is_not_in_the_document_or_not_in_its_own_quote_is_emptied(): void
    {
        $answer = $this->invoiceAnswer();
        // 1.25 is nowhere in the document; the quote is a real line.
        $answer['lines'][0]['unitPrice'] = $this->read('1.25', 'Glycerin USP                2000     kg     1.15');
        // 2000 is in the document, but not in the quoted SLES line.
        $answer['lines'][1]['quantity'] = $this->read('2000', 'SLES 70                     1000     kg     0.98');
        $extraction = $this->readInvoice($answer);

        $draft = $extraction->draft;
        $this->assertSame(['not_in_document'], $draft['lines'][0]['unitPrice']['issues']);
        $this->assertSame(['value_not_in_quote'], $draft['lines'][1]['quantity']['issues']);
        $this->assertNull($draft['lines'][0]['unitPrice']['value']);
        $this->assertNull($draft['lines'][1]['quantity']['value']);
    }

    public function test_a_low_confidence_reading_unsupported_units_currencies_dates_and_types_are_emptied_and_listed(): void
    {
        $answer = $this->invoiceAnswer();
        $answer['header']['reference'] = $this->read('INV-2026-0457', 'Invoice No: INV-2026-0457', 'low');
        $answer['header']['shipmentDate'] = $this->read('15/11/2026', 'Date: 2026-11-15');
        $answer['header']['currency'] = $this->read('XYZ', 'Currency: USD');
        $answer['lines'][0]['unit'] = $this->read('drums', 'Glycerin USP                2000     kg     1.15');
        $answer['charges'][0]['type'] = $this->read('baksheesh', 'Freight                     USD 450.00');
        $extraction = $this->readInvoice($answer);

        $draft = $extraction->draft;
        $this->assertSame(['low_confidence'], $draft['header']['reference']['issues']);
        $this->assertSame(['bad_date'], $draft['header']['shipmentDate']['issues']);
        $this->assertSame(['unsupported_currency'], $draft['header']['currency']['issues']);
        $this->assertSame(['unsupported_unit'], $draft['lines'][0]['unit']['issues']);
        $this->assertSame(['unsupported_charge_type'], $draft['charges'][0]['type']['issues']);
        $this->assertCount(5, $extraction->missing);
        $this->assertContains(['property' => 'header.reference', 'reason' => 'ship_docs.issue.low_confidence'], $extraction->missing);
    }

    public function test_unit_spelling_is_normalised_but_never_converted(): void
    {
        $answer = $this->invoiceAnswer();
        $answer['lines'][0]['unit'] = $this->read('KGS', 'Glycerin USP                2000     kg     1.15');
        $extraction = $this->readInvoice($answer);

        $this->assertSame('kg', $extraction->draft['lines'][0]['unit']['value']);
        $this->assertSame('2000', $extraction->draft['lines'][0]['quantity']['value'], 'the quantity is as printed');
    }

    public function test_a_document_without_a_text_layer_is_marked_unchecked(): void
    {
        $this->documentText = null;
        $extraction = $this->readInvoice();

        $this->assertSame('unverified', $extraction->text_check);
        $this->assertSame(['unverifiable'], $extraction->draft['lines'][0]['unitPrice']['issues']);
        $this->assertSame('1.15', $extraction->draft['lines'][0]['unitPrice']['value'], 'kept, but the reviewer must compare it with the original');
    }

    public function test_an_ambiguous_separator_is_not_a_number(): void
    {
        $this->documentText .= "Misc 1,234\n";
        $answer = $this->invoiceAnswer();
        $answer['charges'][1]['amount'] = $this->read('1,234', 'Misc 1,234');
        $extraction = $this->readInvoice($answer);

        $this->assertSame(['not_numeric'], $extraction->draft['charges'][1]['amount']['issues']);
    }

    public function test_without_the_sessions_consent_nothing_is_stored_and_the_provider_is_not_called(): void
    {
        $this->runUnderConsentSession('another-session');

        $response = $this->post(route('shipping-documents.store'), ['file' => $this->pdf()]);

        $response->assertSessionHas('error');
        $this->assertSame(0, $this->model->callCount());
        $this->assertSame(0, ShippingDocumentExtraction::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_consent_to_another_category_is_not_enough(): void
    {
        $this->runUnderConsentSession('only-coa');
        $this->consentTo([AssistantDataCategory::SupplierCertificate, AssistantDataCategory::FormulaCost]);

        $this->post(route('shipping-documents.store'), ['file' => $this->pdf()])->assertSessionHas('error');

        $this->assertSame(0, $this->model->callCount());
    }

    public function test_the_send_is_logged_by_category_never_by_content(): void
    {
        $this->readInvoice();

        $log = AssistantDisclosure::query()->sole();
        $this->assertSame(['supplier_document'], $log->categories);
        $this->assertSame(ShippingDocumentService::DISCLOSURE_SURFACE, $log->surface);
        $this->assertSame(AssistantRequestStatus::Answered, AssistantRequest::query()->sole()->status);
    }

    public function test_an_unreadable_answer_or_a_provider_failure_keeps_nothing_and_removes_the_file(): void
    {
        $this->model->replyText('not json at all');
        try {
            app(ShippingDocumentService::class)->extract($this->pdf(), null, $this->consentKey);
            $this->fail('An unreadable answer must not be kept.');
        } catch (ShippingDocumentException) {
        }
        $this->model->fail(AssistantException::unreachable());
        try {
            app(ShippingDocumentService::class)->extract($this->pdf(), null, $this->consentKey);
            $this->fail('A provider failure must not be kept.');
        } catch (AssistantException) {
        }

        $this->assertSame(0, ShippingDocumentExtraction::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(2, AssistantRequest::query()->where('status', AssistantRequestStatus::Failed->value)->count());
    }

    public function test_a_reading_cannot_be_edited_or_deleted(): void
    {
        $extraction = $this->readInvoice();

        $this->expectException(ImmutableRecordException::class);
        $extraction->update(['text_check' => 'unverified']);
    }

    public function test_the_upload_rejects_a_file_type_that_is_not_accepted(): void
    {
        $response = $this->post(route('shipping-documents.store'), ['file' => UploadedFile::fake()->create('invoice.exe', 10)]);

        $response->assertSessionHasErrors('file');
        $this->assertSame(0, $this->model->callCount());
    }
}
