<?php

namespace Database\Factories;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Enums\Shipping\ShippingDocumentKind;
use App\Models\ShippingDocumentExtraction;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ShippingDocumentExtraction> */
class ShippingDocumentExtractionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'tenant_id' => fn (): string => (string) app(EnsureDefaultTenantAction::class)()->getKey(),
            'uploaded_by' => null,
            'file_path' => 'shipping-documents/test/'.fake()->unique()->uuid().'.pdf',
            'file_name' => 'invoice.pdf',
            'file_mime' => 'application/pdf',
            'file_size' => 1024,
            'file_sha256' => hash('sha256', fake()->unique()->uuid()),
            'document_kind' => ShippingDocumentKind::CommercialInvoice,
            'text_check' => 'verified',
            'model' => 'test-model',
            'input_tokens' => 0,
            'output_tokens' => 0,
            'draft' => ['header' => [], 'lines' => [], 'charges' => []],
            'missing' => [],
            'raw_answer' => [],
            'created_at' => now(),
        ];
    }
}
