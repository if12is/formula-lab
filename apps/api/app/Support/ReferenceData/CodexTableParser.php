<?php

namespace App\Support\ReferenceData;

use App\Enums\ReferenceData\CodexStandard;
use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Support\CanonicalJson;
use App\Support\DecimalCompare;
use App\Support\DTOs\ReferenceFileParse;

/**
 * E-02: reads the extraction template of Codex CXS 210/211: one row per (oil, property) with the range as the standard prints it. The values are
 * typed in by a person from the standard; this parser only checks the shape and never supplies a number. A range cell that is not a plain decimal
 * becomes null and its text is kept in raw_text; a range whose minimum is above its maximum rejects the file (a typing error must be fixed at the
 * source, not stored).
 */
final class CodexTableParser
{
    public const COLUMNS = [
        'standard', 'oil_key', 'oil_name', 'property', 'min', 'max', 'unit', 'condition_note', 'raw_text',
        'source_url', 'source_page', 'retrieved_on', 'document_version', 'extracted_by', 'reviewed_by', 'reviewed_on',
    ];

    private const PROPERTY = '/^(?:sap|density|iodine|fa:[A-Za-z0-9:]{2,12})$/';

    public function __construct(private ManualCsvReader $reader) {}

    /** @throws ReferenceDataFormatException */
    public function parse(string $csv, string $fileName): ReferenceFileParse
    {
        $rows = $this->reader->read($csv, $fileName, ['standard', 'oil_key', 'oil_name', 'property', ...ManualRowFields::REQUIRED]);
        $problems = [];
        $parsed = [];
        $gaps = ['unreadable_value' => [], 'no_range' => [], 'needs_review' => 0];

        foreach ($rows as ['line' => $line, 'cells' => $cells]) {
            $standard = CodexStandard::tryFrom(strtolower((string) $cells['standard']));
            $property = (string) $cells['property'];
            $oilKey = (string) $cells['oil_key'];

            if ($standard === null) {
                $problems[] = "line {$line}: standard must be one of ".implode(', ', CodexStandard::values());
            }
            if (preg_match(self::PROPERTY, $property) !== 1) {
                $problems[] = "line {$line}: property must be sap, density, iodine or fa:<code>";
            }
            if (preg_match('/^[a-z0-9][a-z0-9_-]{0,78}$/', $oilKey) !== 1) {
                $problems[] = "line {$line}: oil_key must be lowercase letters, digits, - or _";
            }
            if ($cells['oil_name'] === null) {
                $problems[] = "line {$line}: oil_name is empty";
            }

            $source = ManualRowFields::read($cells, $line, $problems);
            $label = ($standard?->value ?? '?')." {$oilKey} {$property}";
            $raw = $cells['raw_text'];
            $range = [];

            foreach (['min', 'max'] as $side) {
                $text = $cells[$side] ?? null;
                $value = $text === null ? null : DecimalText::normalise($text);
                $range[$side] = $value;

                if ($text !== null && $value === null) {
                    $gaps['unreadable_value'][] = "{$label} {$side}: {$text}";
                    $raw = trim(($raw !== null ? $raw.'; ' : '')."{$side}: {$text}");
                }
            }

            if ($range['min'] !== null && $range['max'] !== null && DecimalCompare::compare($range['min'], $range['max']) > 0) {
                $problems[] = "line {$line}: minimum {$range['min']} is above maximum {$range['max']} ({$label})";
            }
            if ($range['min'] === null && $range['max'] === null) {
                $gaps['no_range'][] = $label;
            }
            if ($source['review_status'] === 'needs_review') {
                $gaps['needs_review']++;
            }

            $fields = [
                'standard' => $standard?->value,
                'oil_key' => $oilKey,
                'oil_name' => $cells['oil_name'],
                'property' => $property,
                'unit' => $cells['unit'],
                'condition_note' => $cells['condition_note'],
                'min_value' => $range['min'],
                'max_value' => $range['max'],
                'raw_text' => $raw,
            ] + $source;

            $key = ($standard?->value ?? '?').'|'.$oilKey.'|'.$property;

            if (isset($parsed[$key])) {
                $problems[] = "line {$line}: {$label} appears twice";

                continue;
            }

            $parsed[$key] = ['key' => $key, 'label' => $label, 'hash' => CanonicalJson::hash($fields), 'fields' => $fields];
        }

        if ($problems !== []) {
            throw ReferenceDataFormatException::invalidRows($fileName, $problems);
        }

        $versions = array_values(array_unique(array_filter(array_column(array_column($parsed, 'fields'), 'document_version'))));

        return new ReferenceFileParse($versions[0] ?? null, array_values($parsed), $gaps);
    }

    /** The header of the blank template a person fills in. */
    public static function templateHeader(): string
    {
        return implode(',', self::COLUMNS)."\n";
    }
}
