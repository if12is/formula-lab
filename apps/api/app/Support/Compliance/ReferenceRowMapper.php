<?php

namespace App\Support\Compliance;

use App\Models\CosingEntry;
use App\Models\IfraStandard;
use App\Models\IfraStandardLimit;

/** An imported CosIng entry or IFRA standard as the engine's `CosingRow` / `IfraRow` (packages/engine src/compliance/reference-rules.ts). */
final class ReferenceRowMapper
{
    /** @return array<string, mixed> */
    public function cosing(CosingEntry $entry): array
    {
        return [
            'annex' => $entry->annex->value,
            'refNumber' => $entry->ref_number,
            'entryKey' => $entry->entry_key,
            'chemicalName' => $entry->chemical_name,
            'inciName' => $entry->inci_name,
            'casNumbers' => array_values(array_map('strval', $entry->cas_numbers ?? [])),
            'productType' => $entry->product_type,
            'maxConcentrationRaw' => $entry->max_concentration_raw,
            'maxPercent' => $entry->max_percent,
            'other' => $entry->other,
            'conditions' => $entry->conditions,
            'removed' => $entry->removed_at !== null,
            ...$this->source($entry->document_version, $entry->source_url, $entry->retrieved_at?->format('Y-m-d'), $entry->confidence),
        ];
    }

    /** @return array<string, mixed> */
    public function ifra(IfraStandard $standard): array
    {
        return [
            'standardKey' => $standard->standard_key,
            'name' => $standard->name,
            'casNumbers' => array_values(array_map('strval', $standard->cas_numbers ?? [])),
            'types' => array_values(array_map('strval', $standard->types ?? [])),
            'amendment' => $standard->amendment,
            'prohibitionNotes' => $standard->prohibition_notes,
            'restrictionNotes' => $standard->restriction_notes,
            'removed' => $standard->removed_at !== null,
            'limits' => $standard->limits->map(fn (IfraStandardLimit $limit): array => [
                'category' => $limit->category_code,
                'kind' => $limit->kind->value,
                'limitPercent' => $limit->limit_percent,
                'rawText' => $limit->raw_text,
            ])->sortBy('category')->values()->all(),
            ...$this->source($standard->document_version, $standard->standard_url, $standard->retrieved_at?->format('Y-m-d'), $standard->confidence),
        ];
    }

    /** @return array{documentVersion: string|null, sourceUrl: string, retrievedAt: string, confidence: string} */
    private function source(?string $version, string $url, ?string $retrievedAt, string $confidence): array
    {
        return ['documentVersion' => $version, 'sourceUrl' => $url, 'retrievedAt' => (string) $retrievedAt, 'confidence' => $confidence];
    }
}
