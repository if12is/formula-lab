<?php

namespace Database\Seeders;

use App\Enums\Assistant\AssistantDataCategory;
use App\Enums\TradeMaterialStatus;
use App\Integrations\Anthropic\MessageResponse;
use App\Integrations\Anthropic\MessagesClient;
use App\Models\ShippingDocumentExtraction;
use App\Models\TradeMaterial;
use App\Services\Assistant\AssistantConsentService;
use App\Services\Shipping\ShippingDocumentService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;

/**
 * TEST-FIXTURE data for the shipping-document review screen (P-12): two invented documents (tests/fixtures/shipping) read through the real pipeline
 * (text layer, deterministic checks, records) by a scripted stand-in for the model, so the e2e run needs no network and no key. The invoice is
 * read cleanly; the bill of lading carries what the checks exist for: a freight figure that is not in the document and a value with no quote.
 * Two made-up materials with no price are created so the invoice lines have something to match. Idempotent. Not part of DatabaseSeeder; run with
 * `php artisan db:seed --class=ShippingDocumentDemoSeeder`.
 */
class ShippingDocumentDemoSeeder extends Seeder
{
    public const INVOICE_NAME = 'e2e-demo-invoice.pdf';

    public const BILL_NAME = 'e2e-demo-bill-of-lading.pdf';

    public function run(): void
    {
        foreach (['Glycerin USP' => 'Humectant', 'SLES 70' => 'Surfactant'] as $name => $function) {
            TradeMaterial::query()->firstOrCreate(['trade_name' => $name], ['grade' => null, 'function' => $function, 'status' => TradeMaterialStatus::Active, 'substance_id' => null]);
        }

        $directory = base_path('tests/fixtures/shipping');
        $this->read($directory.'/sample-invoice.pdf', self::INVOICE_NAME, $this->invoice());
        $this->read($directory.'/sample-bill-of-lading.pdf', self::BILL_NAME, $this->billOfLading());
    }

    /** @param  array<string, mixed>  $answer */
    private function read(string $path, string $name, array $answer): void
    {
        if (ShippingDocumentExtraction::query()->where('file_name', $name)->exists()) {
            return;
        }

        app()->instance(MessagesClient::class, new class($answer) implements MessagesClient
        {
            /** @param  array<string, mixed>  $answer */
            public function __construct(private readonly array $answer) {}

            public function create(array $payload): MessageResponse
            {
                return new MessageResponse([['type' => 'tool_use', 'id' => 'toolu_demo', 'name' => 'report_shipping_document', 'input' => $this->answer]], 'tool_use', 0, 0);
            }
        });

        // The "model" above is a scripted stand-in, so nothing leaves the machine; the seeder still consents like a session would (P-10).
        $consent = app(AssistantConsentService::class);
        $key = $consent->sessionKey('demo-seeder');
        if (! $consent->allows($key, [AssistantDataCategory::SupplierDocument])) {
            $consent->grant($key, [AssistantDataCategory::SupplierDocument]);
        }

        app(ShippingDocumentService::class)->extract(new UploadedFile($path, $name, 'application/pdf', null, true), null, $key);
    }

    /** @return array<string, mixed> */
    private function invoice(): array
    {
        $row = fn (string $name, string $qty, string $price): string => str_pad($name, 29).str_pad($qty, 9).'kg     '.$price;
        $line = fn (string $name, string $qty, string $price): array => [
            'material' => $this->field($name, $row($name, $qty, $price)),
            'quantity' => $this->field($qty, $row($name, $qty, $price)),
            'unit' => $this->field('kg', $row($name, $qty, $price)),
            'unitPrice' => $this->field($price, $row($name, $qty, $price)),
            'packages' => $this->field(null, null),
        ];
        $charge = fn (string $type, string $amount, string $quote): array => ['type' => $this->field($type, $quote), 'amount' => $this->field($amount, $quote), 'currency' => $this->field('USD', $quote)];

        return [
            'documentKind' => 'commercial_invoice',
            'header' => [
                'reference' => $this->field('INV-2026-0457', 'Invoice No: INV-2026-0457'),
                'supplierName' => $this->field('Delta Chemicals Co', 'Seller: Delta Chemicals Co'),
                'shipmentDate' => $this->field('2026-11-15', 'Date: 2026-11-15'),
                'currency' => $this->field('USD', 'Currency: USD'),
            ],
            'lines' => [$line('Glycerin USP', '2000', '1.15'), $line('SLES 70', '1000', '0.98')],
            'charges' => [
                $charge('freight', '450.00', 'Freight                      USD 450.00'),
                $charge('insurance', '60.00', 'Insurance                    USD 60.00'),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function billOfLading(): array
    {
        $goods = 'Glycerin USP                  2000 kg        100';

        return [
            'documentKind' => 'bill_of_lading',
            'header' => [
                'reference' => $this->field('BL-778812', 'B/L No: BL-778812'),
                'supplierName' => $this->field('Delta Chemicals Co', 'Shipper: Delta Chemicals Co'),
                'shipmentDate' => $this->field('2026-11-10', 'Shipped on board: 2026-11-10'),
                // Not on the document: the checks must empty it.
                'currency' => $this->field('EUR', 'Currency: EUR'),
            ],
            'lines' => [[
                'material' => $this->field('Glycerin USP', $goods),
                'quantity' => $this->field('2000', $goods),
                'unit' => $this->field('kg', $goods),
                'unitPrice' => $this->field(null, null),
                'packages' => $this->field('100', $goods),
            ]],
            'charges' => [[
                // A figure that is not in the quoted line.
                'type' => $this->field('freight', 'Ocean freight prepaid         USD 450.00'),
                'amount' => $this->field('480.00', 'Ocean freight prepaid         USD 450.00', 'low'),
                'currency' => $this->field('USD', 'Ocean freight prepaid         USD 450.00'),
            ]],
        ];
    }

    /** @return array<string, mixed> */
    private function field(?string $value, ?string $quote, string $reading = 'high'): array
    {
        return ['value' => $value, 'quote' => $quote, 'page' => 1, 'readingConfidence' => $reading];
    }
}
