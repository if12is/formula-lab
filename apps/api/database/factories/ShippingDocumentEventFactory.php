<?php

namespace Database\Factories;

use App\Enums\Shipping\ShippingDocumentStatus;
use App\Models\ShippingDocumentEvent;
use App\Models\ShippingDocumentExtraction;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ShippingDocumentEvent> */
class ShippingDocumentEventFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'shipping_document_extraction_id' => ShippingDocumentExtraction::factory(),
            'status' => ShippingDocumentStatus::Extracted,
            'user_id' => null,
            'occurred_at' => now(),
            'reason' => null,
            'decisions' => null,
            'shipment_id' => null,
        ];
    }
}
