<?php

namespace App\Actions\Shipping;

use App\Exceptions\Domain\ShippingDocumentException;
use App\Support\Security\SafeFileName;
use Illuminate\Http\UploadedFile;

/** Keeps an uploaded invoice or bill of lading on the private disk and returns what identifies it: where, its name, type, size and SHA-256. */
final class StoreShippingDocumentFileAction
{
    /**
     * @return array{path: string, name: string, mime: string, size: int, sha256: string}
     *
     * @throws ShippingDocumentException When the file cannot be read or stored.
     */
    public function __invoke(UploadedFile $file): array
    {
        $hash = hash_file('sha256', $file->getRealPath());
        $path = $file->store((string) config('shipping_documents.directory'), (string) config('shipping_documents.disk'));

        if ($hash === false || $path === false) {
            throw ShippingDocumentException::documentUnreadable();
        }

        return [
            'path' => $path,
            'name' => SafeFileName::from($file->getClientOriginalName()),
            'mime' => (string) ($file->getMimeType() ?? $file->getClientMimeType()),
            'size' => (int) $file->getSize(),
            'sha256' => $hash,
        ];
    }
}
