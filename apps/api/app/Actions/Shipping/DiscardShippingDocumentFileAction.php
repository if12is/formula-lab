<?php

namespace App\Actions\Shipping;

use Illuminate\Support\Facades\Storage;

/** Removes an uploaded shipping document from the private disk when its reading is abandoned. */
final class DiscardShippingDocumentFileAction
{
    public function __invoke(string $path): void
    {
        Storage::disk((string) config('shipping_documents.disk'))->delete($path);
    }
}
