<?php

namespace App\Enums\Shipping;

use App\Enums\Concerns\HasOptions;

/** What the model says the uploaded document is. Only a description: nothing is decided by it. */
enum ShippingDocumentKind: string
{
    use HasOptions;

    case CommercialInvoice = 'commercial_invoice';
    case BillOfLading = 'bill_of_lading';
    case Other = 'other';

    public function label(): string
    {
        return __('ship_docs.enums.kind.'.$this->value);
    }
}
