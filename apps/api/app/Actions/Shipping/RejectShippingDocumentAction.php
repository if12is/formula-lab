<?php

namespace App\Actions\Shipping;

use App\Enums\Shipping\ShippingDocumentStatus;
use App\Exceptions\Domain\ShippingDocumentException;
use App\Models\ShippingDocumentEvent;
use App\Models\ShippingDocumentExtraction;
use Illuminate\Support\Facades\DB;

/** A person rejects a reading: no shipment is created and the reason is kept. A reading is decided once. */
final class RejectShippingDocumentAction
{
    /** @throws ShippingDocumentException When it was already decided. */
    public function __invoke(ShippingDocumentExtraction $extraction, string $reason, ?int $userId): ShippingDocumentEvent
    {
        return DB::transaction(function () use ($extraction, $reason, $userId): ShippingDocumentEvent {
            ShippingDocumentExtraction::query()->whereKey($extraction->getKey())->lockForUpdate()->firstOrFail();

            $status = $extraction->status();
            if ($status->isFinal()) {
                throw ShippingDocumentException::alreadyDecided($status->value);
            }

            return ShippingDocumentEvent::query()->create([
                'shipping_document_extraction_id' => $extraction->getKey(),
                'status' => ShippingDocumentStatus::Rejected,
                'user_id' => $userId,
                'occurred_at' => now(),
                'reason' => $reason,
            ]);
        });
    }
}
