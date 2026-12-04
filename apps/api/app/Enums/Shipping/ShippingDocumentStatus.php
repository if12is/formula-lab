<?php

namespace App\Enums\Shipping;

use App\Enums\Concerns\HasOptions;

/** Where a shipping-document reading stands. Only `extracted` is open: `confirmed` and `rejected` are final, and the status is the latest event (append-only). */
enum ShippingDocumentStatus: string
{
    use HasOptions;

    case Extracted = 'extracted';
    case Confirmed = 'confirmed';
    case Rejected = 'rejected';

    /** The labels live in lang/{ar,en}/ship_docs.php (`ship_docs.enums.status.<value>`), with the rest of the screen's text. */
    public function label(): string
    {
        return __('ship_docs.enums.status.'.$this->value);
    }

    public function isFinal(): bool
    {
        return $this !== self::Extracted;
    }
}
