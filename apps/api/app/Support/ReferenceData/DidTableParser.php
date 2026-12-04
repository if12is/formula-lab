<?php

namespace App\Support\ReferenceData;

use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Support\CanonicalJson;
use App\Support\DTOs\ReferenceFileParse;

/**
 * E-05: reads the extraction template of the DID list (Detergents Ingredients Database, Part A): one row per (substance, parameter). The parameter
 * codes and labels are whatever the list's column headings say; nothing here names or supplies a parameter. A value that is not a plain decimal is
 * kept as written in `raw` and its numeric value stays null.
 */
final class DidTableParser
{
    public const COLUMNS = [
        'did_number', 'name', 'cas', 'ec', 'parameter', 'label', 'value', 'unit',
        'source_url', 'source_page', 'retrieved_on', 'document_version', 'extracted_by', 'reviewed_by', 'reviewed_on',
    ];

    public function __construct(private ManualCsvReader $reader) {}

    /** @throws ReferenceDataFormatException */
    public function parse(string $csv, string $fileName): ReferenceFileParse
    {
        $rows = $this->reader->read($csv, $fileName, ['did_number', 'name', 'parameter', ...ManualRowFields::REQUIRED]);
        $problems = [];
        $entries = [];
        $gaps = ['without_cas' => [], 'unreadable_value' => [], 'invalid_cas_checksum' => [], 'needs_review' => 0];

        foreach ($rows as ['line' => $line, 'cells' => $cells]) {
            $number = (string) $cells['did_number'];
            $code = strtolower((string) $cells['parameter']);

            if ($cells['name'] === null) {
                $problems[] = "line {$line}: name is empty";
            }
            if (preg_match('/^[a-z0-9_]{1,40}$/', $code) !== 1) {
                $problems[] = "line {$line}: parameter must be lowercase letters, digits or _";
            }

            $source = ManualRowFields::read($cells, $line, $problems);
            $entry = $entries[$number] ?? null;

            if ($entry !== null && $entry['name'] !== $cells['name']) {
                $problems[] = "line {$line}: DID number {$number} is named differently on another row";

                continue;
            }

            if ($entry === null) {
                $cas = CasNumbers::read($cells['cas']);
                $entry = [
                    'did_number' => $number,
                    'name' => $cells['name'],
                    'cas_raw' => $cells['cas'],
                    'cas_numbers' => $cas['numbers'],
                    'ec_raw' => $cells['ec'],
                    'parameters' => [],
                ] + $source;

                if ($cas['numbers'] === []) {
                    $gaps['without_cas'][] = $number;
                }
                foreach ($cas['invalid_checksums'] as $bad) {
                    $gaps['invalid_cas_checksum'][] = "{$number}: {$bad}";
                }
                if ($source['review_status'] === 'needs_review') {
                    $gaps['needs_review']++;
                }
            }

            if (isset($entry['parameters'][$code])) {
                $problems[] = "line {$line}: parameter {$code} appears twice for DID number {$number}";

                continue;
            }

            $rawValue = $cells['value'];
            $value = $rawValue === null ? null : DecimalText::normalise($rawValue);

            if ($rawValue !== null && $value === null) {
                $gaps['unreadable_value'][] = "{$number} {$code}: {$rawValue}";
            }

            $entry['parameters'][$code] = ['label' => $cells['label'], 'value' => $value, 'raw' => $rawValue, 'unit' => $cells['unit'], 'page' => $cells['source_page']];
            $entries[$number] = $entry;
        }

        if ($problems !== []) {
            throw ReferenceDataFormatException::invalidRows($fileName, $problems);
        }

        $parsed = [];
        foreach ($entries as $number => $fields) {
            ksort($fields['parameters']);
            $parsed[] = ['key' => $number, 'label' => "{$number} {$fields['name']}", 'hash' => CanonicalJson::hash($fields), 'fields' => $fields];
        }

        $versions = array_values(array_unique(array_filter(array_column(array_column($parsed, 'fields'), 'document_version'))));

        return new ReferenceFileParse($versions[0] ?? null, $parsed, $gaps);
    }
}
