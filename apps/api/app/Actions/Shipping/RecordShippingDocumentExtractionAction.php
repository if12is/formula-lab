<?php

namespace App\Actions\Shipping;

use App\Enums\Shipping\ShippingDocumentStatus;
use App\Models\ShippingDocumentEvent;
use App\Models\ShippingDocumentExtraction;
use Illuminate\Support\Facades\DB;

/** Writes one reading and its opening `extracted` event in one transaction. Nothing it writes is a shipment: that happens only on confirmation. */
final class RecordShippingDocumentExtractionAction
{
    /**
     * @param  array{path: string, name: string, mime: string, size: int, sha256: string}  $file
     * @param  array{document_kind: string, text_check: string, model: string, input_tokens: int, output_tokens: int, draft: array<string, mixed>, missing: list<array<string, string>>, raw_answer: array<string, mixed>}  $reading
     */
    public function __invoke(string $tenantId, array $file, array $reading, ?int $userId): ShippingDocumentExtraction
    {
        return DB::transaction(function () use ($tenantId, $file, $reading, $userId): ShippingDocumentExtraction {
            $extraction = ShippingDocumentExtraction::query()->create([
                'tenant_id' => $tenantId,
                'uploaded_by' => $userId,
                'file_path' => $file['path'],
                'file_name' => $file['name'],
                'file_mime' => $file['mime'],
                'file_size' => $file['size'],
                'file_sha256' => $file['sha256'],
                ...$reading,
                'created_at' => now(),
            ]);

            ShippingDocumentEvent::query()->create([
                'shipping_document_extraction_id' => $extraction->getKey(),
                'status' => ShippingDocumentStatus::Extracted,
                'user_id' => $userId,
                'occurred_at' => now(),
            ]);

            return $extraction;
        });
    }
}
