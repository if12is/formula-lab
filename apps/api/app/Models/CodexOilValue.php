<?php

namespace App\Models;

use App\Casts\DecimalString;
use App\Enums\ReferenceData\CodexStandard;
use App\Enums\ReferenceData\ReviewStatus;
use Database\Factories\CodexOilValueFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** One range of a Codex CXS 210/211 table (SAP, relative density, iodine value or one fatty acid), typed in from the standard with its page and a review flag. Written only by the importer. */
class CodexOilValue extends Model
{
    /** @use HasFactory<CodexOilValueFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'standard', 'oil_key', 'oil_name', 'property', 'unit', 'condition_note', 'min_value', 'max_value', 'raw_text', 'source_url', 'source_page',
        'document_version', 'retrieved_at', 'confidence', 'extracted_by', 'reviewed_by', 'reviewed_on', 'review_status', 'row_hash',
        'first_import_id', 'last_import_id', 'removed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'standard' => CodexStandard::class,
            'review_status' => ReviewStatus::class,
            'min_value' => DecimalString::class,
            'max_value' => DecimalString::class,
            'retrieved_at' => 'date:Y-m-d',
            'reviewed_on' => 'date:Y-m-d',
            'removed_at' => 'datetime',
        ];
    }
}
