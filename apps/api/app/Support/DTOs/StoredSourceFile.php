<?php

namespace App\Support\DTOs;

/** A downloaded (or supplied) source file as kept for audit: its name, SHA-256, size and where the copy is stored (null when nothing was stored). */
final readonly class StoredSourceFile
{
    public function __construct(
        public string $fileName,
        public string $sha256,
        public int $bytes,
        public ?string $storedPath,
        public string $absolutePath,
    ) {}
}
