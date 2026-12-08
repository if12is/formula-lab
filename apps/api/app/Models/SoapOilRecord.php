<?php

namespace App\Models;

use App\Casts\DecimalString;
use App\Enums\ReferenceData\SoapOilCategory;
use Database\Factories\SoapOilRecordFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One oil, fat, butter, wax or fatty acid of the soapformulator.com open database (ODbL), with the document it cites (E-08). Written only by the importer.
 *
 * @property list<string> $aliases
 * @property list<string> $cas
 * @property array<string, array{min: string|null, max: string|null, typical: string|null}> $fatty_acids
 */
class SoapOilRecord extends Model
{
    /** @use HasFactory<SoapOilRecordFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'oil_key', 'name', 'category', 'inci', 'aliases', 'cas', 'sap_min', 'sap_typical', 'sap_max', 'iodine_min', 'iodine_typical', 'iodine_max',
        'fatty_acids', 'disputed_note', 'not_for_soap_note', 'primary_publisher', 'primary_document', 'primary_url', 'primary_date', 'primary_is_codex',
        'source_url', 'retrieved_at', 'confidence', 'row_hash', 'first_import_id', 'last_import_id', 'removed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'category' => SoapOilCategory::class,
            'aliases' => 'array',
            'cas' => 'array',
            'fatty_acids' => 'array',
            'sap_min' => DecimalString::class,
            'sap_typical' => DecimalString::class,
            'sap_max' => DecimalString::class,
            'iodine_min' => DecimalString::class,
            'iodine_typical' => DecimalString::class,
            'iodine_max' => DecimalString::class,
            'primary_is_codex' => 'boolean',
            'retrieved_at' => 'date:Y-m-d',
            'removed_at' => 'datetime',
        ];
    }
}
