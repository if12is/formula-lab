<?php

namespace App\Support\ReferenceData;

use App\Enums\ReferenceData\CosingAnnex;
use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Support\CanonicalJson;
use App\Support\DTOs\ReferenceFileParse;
use Carbon\CarbonImmutable;

/**
 * Reads one CosIng annex export (the CSV of https://api.tech.ec.europa.eu/cosing20/1.0/api/annexes/{annex}/export-csv): a few lines of
 * metadata ("Last update: dd/mm/yyyy"), a header row, then one row per entry, with quoted multi-line cells. Columns are found by their
 * header text, never by position, so a reordered export still reads right. Nothing is guessed: an unreadable concentration stays text.
 */
final class CosingCsvParser
{
    /** Header text (lowercased) => the field it fills. */
    private const COLUMNS = [
        'reference number' => 'ref_number',
        'chemical name / inn' => 'chemical_name',
        'chemical name' => 'chemical_name',
        'name of common ingredients glossary' => 'inci_name',
        'colour index number / name of common ingredients glossary' => 'inci_name',
        'cas number' => 'cas_raw',
        'ec number' => 'ec_raw',
        'color' => 'colour',
        'product type, body parts' => 'product_type',
        'maximum concentration in ready for use preparation' => 'max_concentration_raw',
        'other' => 'other',
        'wording of conditions of use and warnings' => 'conditions',
        'regulation' => 'regulation',
        'other directives/regulations' => 'other_regulations',
        'sccs opinions' => 'sccs_opinions',
        'chemical/iupac name' => 'iupac_name',
        'identified ingredients or substances e.g.' => 'identified_ingredients',
        'cmr' => 'cmr',
        'update date' => 'updated_on',
    ];

    private const REQUIRED = ['ref_number', 'chemical_name'];

    /** Fields every row carries, so that a row hash does not depend on which columns this annex has. */
    private const FIELDS = [
        'ref_number', 'chemical_name', 'inci_name', 'cas_raw', 'ec_raw', 'colour', 'product_type', 'max_concentration_raw', 'other', 'conditions',
        'regulation', 'other_regulations', 'sccs_opinions', 'iupac_name', 'identified_ingredients', 'cmr', 'updated_on',
    ];

    /** @throws ReferenceDataFormatException */
    public function parse(string $csv, CosingAnnex $annex, string $fileName): ReferenceFileParse
    {
        $records = $this->records($csv);
        $headerAt = null;

        foreach ($records as $index => $record) {
            if (in_array('reference number', array_map(fn (string $cell): string => mb_strtolower(trim($cell)), $record), true)) {
                $headerAt = $index;
                break;
            }
        }

        if ($headerAt === null) {
            throw ReferenceDataFormatException::missingHeader($fileName, 'Reference Number');
        }

        $metadata = array_slice($records, 0, $headerAt);
        $map = [];
        $unmapped = [];

        foreach ($records[$headerAt] as $column => $header) {
            $field = self::COLUMNS[mb_strtolower(trim($header))] ?? null;

            if ($field === null) {
                if (trim($header) !== '') {
                    $unmapped[] = trim($header);
                }

                continue;
            }

            $map[$column] = $field;
        }

        foreach (self::REQUIRED as $field) {
            if (! in_array($field, $map, true)) {
                throw ReferenceDataFormatException::missingHeader($fileName, $field);
            }
        }

        $rows = [];
        $seen = [];
        $gaps = ['without_cas' => 0, 'concentration_kept_as_text' => 0, 'invalid_cas_checksum' => [], 'malformed_rows' => [], 'duplicate_identity' => [], 'unmapped_columns' => $unmapped];
        $width = count($records[$headerAt]);

        foreach (array_slice($records, $headerAt + 1, null, true) as $line => $record) {
            if (count($record) === 1 && trim($record[0]) === '') {
                continue;
            }

            if (count($record) !== $width) {
                $gaps['malformed_rows'][] = $line + 1;

                continue;
            }

            $fields = array_fill_keys(self::FIELDS, null);

            foreach ($map as $column => $field) {
                $value = trim(str_replace("\r\n", "\n", $record[$column]));
                $fields[$field] = $value === '' ? null : $value;
            }

            $fields['updated_on'] = $this->isoDate($fields['updated_on']);
            $cas = CasNumbers::read($fields['cas_raw']);
            $percent = $this->plainPercent($fields['max_concentration_raw']);

            if ($cas['numbers'] === []) {
                $gaps['without_cas']++;
            }

            foreach ($cas['invalid_checksums'] as $number) {
                $gaps['invalid_cas_checksum'][] = "{$annex->value} {$fields['ref_number']} {$number}";
            }

            if ($fields['max_concentration_raw'] !== null && $percent === null) {
                $gaps['concentration_kept_as_text']++;
            }

            $key = $fields['ref_number'].':'.substr(sha1(mb_strtolower(preg_replace('/\s+/u', ' ', (string) $fields['chemical_name']) ?? '')), 0, 12);

            if (isset($seen[$key])) {
                $seen[$key]++;
                $gaps['duplicate_identity'][] = "{$annex->value} {$fields['ref_number']}";
                $key .= '#'.$seen[$key];
            } else {
                $seen[$key] = 1;
            }

            $rows[] = [
                'key' => $key,
                'label' => "{$annex->value} {$fields['ref_number']} ".mb_substr((string) $fields['chemical_name'], 0, 80),
                'hash' => hash('sha256', CanonicalJson::encode($fields)),
                'fields' => $fields + ['cas_numbers' => $cas['numbers'], 'max_percent' => $percent],
            ];
        }

        if ($rows === []) {
            throw ReferenceDataFormatException::noRows($fileName);
        }

        return new ReferenceFileParse($this->documentVersion($metadata), $rows, $gaps);
    }

    /** @return list<list<string>> */
    private function records(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $csv);
        rewind($stream);
        $records = [];

        while (($record = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            $records[] = array_map(fn (?string $cell): string => (string) $cell, $record);
        }

        fclose($stream);

        return $records;
    }

    /** "Last update: 13/11/2026" from the annex title line, as ISO text with the file's own words kept. */
    private function documentVersion(array $metadata): ?string
    {
        foreach ($metadata as $record) {
            foreach ($record as $cell) {
                if (preg_match('/^Last update:\s*(\d{2}\/\d{2}\/\d{4})$/i', trim($cell), $match) === 1) {
                    return 'Last update: '.$match[1];
                }
            }
        }

        return null;
    }

    private function isoDate(?string $value): ?string
    {
        if ($value === null || preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $value, $match) !== 1) {
            return null;
        }

        return checkdate((int) $match[2], (int) $match[1], (int) $match[3]) ? CarbonImmutable::create((int) $match[3], (int) $match[2], (int) $match[1])->toDateString() : null;
    }

    /** A number only when the cell is exactly "<number> %" (dot or comma decimal); every conditional wording stays text. */
    private function plainPercent(?string $cell): ?string
    {
        if ($cell !== null && preg_match('/^\s*(\d+(?:[.,]\d+)?)\s*%\s*$/', $cell, $match) === 1) {
            return DecimalText::normalise($match[1]);
        }

        return null;
    }
}
