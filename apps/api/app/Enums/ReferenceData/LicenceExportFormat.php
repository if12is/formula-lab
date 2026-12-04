<?php

namespace App\Enums\ReferenceData;

use App\Enums\Concerns\HasOptions;

/** The formats the licence register can be exported in (E-12). */
enum LicenceExportFormat: string
{
    use HasOptions;

    case Csv = 'csv';
    case Markdown = 'md';
    case Json = 'json';

    public function mime(): string
    {
        return match ($this) {
            self::Csv => 'text/csv; charset=UTF-8',
            self::Markdown => 'text/markdown; charset=UTF-8',
            self::Json => 'application/json',
        };
    }
}
