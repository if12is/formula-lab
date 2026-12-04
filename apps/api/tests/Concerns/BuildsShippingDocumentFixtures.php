<?php

namespace Tests\Concerns;

use App\Models\ShippingDocumentExtraction;
use App\Services\Shipping\ShippingDocumentService;
use App\Support\Coa\DocumentTextReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\fakes\anthropic\FakeMessagesClient;

/**
 * A scripted shipping-document reading (P-12): a fake model (no network), a fake document-text reader and a small PDF upload. The invoice text
 * and its figures are TEST FIXTURES (the same invented invoice as tests/fixtures/shipping/sample-invoice.pdf), not data of a real supplier.
 */
trait BuildsShippingDocumentFixtures
{
    use GrantsAssistantConsent;

    protected FakeMessagesClient $model;

    /** The text the server "reads" from the uploaded PDF; null = a scan with no text layer. */
    protected ?string $documentText = "COMMERCIAL INVOICE (TEST FIXTURE - invented data)\nInvoice No: INV-2026-0457\nDate: 2026-11-15\nSeller: Delta Chemicals Co\nCurrency: USD\n\nDescription                 Qty      Unit   Unit price\nGlycerin USP                2000     kg     1.15\nSLES 70                     1000     kg     0.98\n\nFreight                     USD 450.00\nInsurance                   USD 60.00\n";

    protected function setUpShippingDocuments(): void
    {
        Storage::fake((string) config('shipping_documents.disk'));
        // P-10: a supplier document reaches the (fake) provider only with the session's consent, so these tests run in a consented session.
        $this->runUnderConsentSession();
        $this->consentTo();
        $this->model = FakeMessagesClient::bind($this->app);
        $text = fn (): ?string => $this->documentText;
        $this->app->instance(DocumentTextReader::class, new class($text) implements DocumentTextReader
        {
            public function __construct(private readonly \Closure $text) {}

            public function read(string $absolutePath, string $mime): ?string
            {
                return ($this->text)();
            }
        });
    }

    protected function pdf(string $name = 'invoice.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n");
    }

    /**
     * One field of the model's answer; every key the schema requires is present.
     *
     * @return array<string, mixed>
     */
    protected function read(?string $value, ?string $quote, string $confidence = 'high'): array
    {
        return ['value' => $value, 'quote' => $quote, 'page' => 1, 'readingConfidence' => $confidence];
    }

    /**
     * The model's answer for the fixture invoice, with any part replaced.
     *
     * @param  array<string, mixed>  $overrides  Top-level keys (header, lines, charges, documentKind) replaced as a whole.
     * @return array<string, mixed>
     */
    protected function invoiceAnswer(array $overrides = []): array
    {
        $line = fn (string $name, string $qty, string $price, string $row): array => [
            'material' => $this->read($name, $row),
            'quantity' => $this->read($qty, $row),
            'unit' => $this->read('kg', $row),
            'unitPrice' => $this->read($price, $row),
            'packages' => $this->read(null, null),
        ];
        $charge = fn (string $type, string $amount, string $row): array => [
            'type' => $this->read($type, $row),
            'amount' => $this->read($amount, $row),
            'currency' => $this->read('USD', $row),
        ];

        return [
            'documentKind' => 'commercial_invoice',
            'header' => [
                'reference' => $this->read('INV-2026-0457', 'Invoice No: INV-2026-0457'),
                'supplierName' => $this->read('Delta Chemicals Co', 'Seller: Delta Chemicals Co'),
                'shipmentDate' => $this->read('2026-11-15', 'Date: 2026-11-15'),
                'currency' => $this->read('USD', 'Currency: USD'),
            ],
            'lines' => [
                $line('Glycerin USP', '2000', '1.15', 'Glycerin USP                2000     kg     1.15'),
                $line('SLES 70', '1000', '0.98', 'SLES 70                     1000     kg     0.98'),
            ],
            'charges' => [
                $charge('freight', '450.00', 'Freight                     USD 450.00'),
                $charge('insurance', '60.00', 'Insurance                   USD 60.00'),
            ],
            ...$overrides,
        ];
    }

    /** @param  array<string, mixed>|null  $answer */
    protected function readInvoice(?array $answer = null): ShippingDocumentExtraction
    {
        $this->model->callTool('report_shipping_document', $answer ?? $this->invoiceAnswer());

        return app(ShippingDocumentService::class)->extract($this->pdf(), null, $this->consentKey);
    }
}
