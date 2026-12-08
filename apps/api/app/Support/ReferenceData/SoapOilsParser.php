<?php

namespace App\Support\ReferenceData;

use App\Enums\ReferenceData\SoapOilCategory;
use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Support\CanonicalJson;
use App\Support\Clock\Clock;
use App\Support\DecimalCompare;
use App\Support\DTOs\ReferenceFileParse;

/**
 * E-08: reads the open oil database of soapformulator.com (`/data/oils.json`): one record per oil with its saponification value (mg KOH/g), iodine value and
 * fatty-acid profile, each naming its primary document. Nothing is supplied here: a value the file leaves out stays null (and is counted as a gap), a number
 * is kept exactly as the file prints it (no float arithmetic), and a record that cannot be stored (no id, no name, a range with its minimum above its
 * maximum, an unknown category) rejects the whole file so the mistake is fixed at the source. The file's own `license` field must still name ODbL: if it
 * does not, nothing is imported until the new terms have been read.
 */
final class SoapOilsParser
{
    private const SAMPLE = 500;

    public function __construct(private Clock $clock) {}

    /** @throws ReferenceDataFormatException */
    public function parse(string $json, string $fileName): ReferenceFileParse
    {
        $data = json_decode($json, true);

        if (! is_array($data) || ! is_array($data['records'] ?? null)) {
            throw ReferenceDataFormatException::missingPart($fileName, 'records');
        }

        $marker = (string) config('reference_data.soap_oils.licence_marker');
        $licence = is_string($data['license'] ?? null) ? $data['license'] : '';

        if (! str_contains(strtolower($licence), $marker)) {
            throw ReferenceDataFormatException::licenceNotRecognised($fileName, $licence === '' ? '-' : $licence, 'ODbL');
        }

        $today = $this->clock->now()->toDateString();
        $problems = [];
        $rows = [];
        $gaps = ['no_sap' => [], 'no_iodine' => [], 'no_fatty_acids' => [], 'disputed' => [], 'not_for_soap' => [], 'primary_is_codex' => 0, 'no_inci' => 0, 'no_cas' => 0, 'unreadable_value' => []];

        foreach ($data['records'] as $index => $record) {
            $line = 'record '.($index + 1);

            if (! is_array($record)) {
                $problems[] = "{$line}: not an object";

                continue;
            }

            $row = $this->row($record, $line, $today, $gaps, $problems);

            if ($row === null) {
                continue;
            }

            if (isset($rows[$row['key']])) {
                $problems[] = "{$line}: id {$row['key']} appears twice";

                continue;
            }

            $rows[$row['key']] = $row;
        }

        if ($problems !== []) {
            throw ReferenceDataFormatException::invalidRows($fileName, $problems);
        }

        if ($rows === []) {
            throw ReferenceDataFormatException::noRows($fileName);
        }

        return new ReferenceFileParse(null, array_values($rows), $gaps);
    }

    /**
     * @param  array<string, mixed>  $record
     * @param  array<string, mixed>  $gaps
     * @param  list<string>  $problems
     * @return array{key: string, label: string, hash: string, fields: array<string, mixed>}|null
     */
    private function row(array $record, string $line, string $today, array &$gaps, array &$problems): ?array
    {
        $key = is_string($record['id'] ?? null) ? trim($record['id']) : '';
        $name = $this->text($record['name'] ?? null);
        $category = SoapOilCategory::tryFrom((string) ($record['category'] ?? ''));

        if (preg_match('/^[a-z0-9][a-z0-9_-]{0,78}$/', $key) !== 1) {
            $problems[] = "{$line}: id must be lowercase letters, digits, - or _";

            return null;
        }
        if ($name === null) {
            $problems[] = "{$line} ({$key}): name is empty";
        }
        if ($category === null) {
            $problems[] = "{$line} ({$key}): unknown category ".json_encode($record['category'] ?? null);
        }

        $sap = $this->range($record['sapKohMgPerG'] ?? null, "{$key} sap", $gaps, $problems);
        $iodine = $this->range($record['iodineValue'] ?? null, "{$key} iodine", $gaps, $problems);
        $acids = [];

        foreach (is_array($record['fattyAcidsPercent'] ?? null) ? $record['fattyAcidsPercent'] : [] as $acid => $values) {
            $acids[(string) $acid] = $this->range($values, "{$key} {$acid}", $gaps, $problems) ?? ['min' => null, 'max' => null, 'typical' => null];
        }

        $primary = is_array($record['provenance']['primary'] ?? null) ? $record['provenance']['primary'] : [];
        $publisher = $this->text($primary['publisher'] ?? null);

        if ($publisher === null) {
            $problems[] = "{$line} ({$key}): the record names no primary document";
        }

        $isCodex = $publisher !== null && str_contains(strtolower($publisher), (string) config('reference_data.soap_oils.codex_publisher_marker'));
        $disputed = $this->text($record['disputed'] ?? null);
        $notForSoap = $this->text($record['notForSoap'] ?? null);

        $sap === null && $this->sample($gaps['no_sap'], $key);
        $iodine === null && $this->sample($gaps['no_iodine'], $key);
        $acids === [] && $this->sample($gaps['no_fatty_acids'], $key);
        $disputed !== null && $this->sample($gaps['disputed'], $key);
        $notForSoap !== null && $this->sample($gaps['not_for_soap'], $key);
        $gaps['primary_is_codex'] += $isCodex ? 1 : 0;
        $gaps['no_inci'] += $this->text($record['inci'] ?? null) === null ? 1 : 0;
        $gaps['no_cas'] += $this->strings($record['cas'] ?? null) === [] ? 1 : 0;

        if ($name === null || $category === null || $publisher === null) {
            return null;
        }

        $fields = [
            'oil_key' => $key,
            'name' => $name,
            'category' => $category->value,
            'inci' => $this->text($record['inci'] ?? null),
            'aliases' => $this->strings($record['aliases'] ?? null),
            'cas' => $this->strings($record['cas'] ?? null),
            'sap_min' => $sap['min'] ?? null,
            'sap_typical' => $sap['typical'] ?? null,
            'sap_max' => $sap['max'] ?? null,
            'iodine_min' => $iodine['min'] ?? null,
            'iodine_typical' => $iodine['typical'] ?? null,
            'iodine_max' => $iodine['max'] ?? null,
            'fatty_acids' => $acids,
            'disputed_note' => $disputed,
            'not_for_soap_note' => $notForSoap,
            'primary_publisher' => $publisher,
            'primary_document' => $this->text($primary['document'] ?? null),
            'primary_url' => $this->text($primary['url'] ?? null),
            'primary_date' => $this->text($primary['documentDate'] ?? null),
            'primary_is_codex' => $isCodex,
            'source_url' => str_replace('{key}', rawurlencode($key), (string) config('reference_data.soap_oils.record_url')),
        ];

        return [
            'key' => $key,
            'label' => "{$key} {$name}",
            'hash' => CanonicalJson::hash($fields),
            'fields' => $fields + ['retrieved_at' => $today],
        ];
    }

    /**
     * A {min, max, typical} object as exact decimal text, null when the object is absent or has no number. A value that is not a plain non-negative number
     * is a gap (named in the report) and stays null; a minimum above the maximum is a problem of the file.
     *
     * @param  array<string, mixed>  $gaps
     * @param  list<string>  $problems
     * @return array{min: string|null, max: string|null, typical: string|null}|null
     */
    private function range(mixed $value, string $label, array &$gaps, array &$problems): ?array
    {
        if (! is_array($value)) {
            return null;
        }

        $range = [];

        foreach (['min', 'max', 'typical'] as $side) {
            $raw = $value[$side] ?? null;
            $text = is_int($raw) ? (string) $raw : (is_float($raw) ? json_encode($raw) : (is_string($raw) ? $raw : null));
            $range[$side] = $text === null ? null : DecimalText::normalise($text);

            if ($raw !== null && $range[$side] === null) {
                $this->sample($gaps['unreadable_value'], "{$label} {$side}");
            }
        }

        if ($range['min'] !== null && $range['max'] !== null && DecimalCompare::compare($range['min'], $range['max']) > 0) {
            $problems[] = "{$label}: minimum {$range['min']} is above maximum {$range['max']}";
        }

        return $range['min'] === null && $range['max'] === null && $range['typical'] === null ? null : $range;
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /** @return list<string> */
    private function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter(array_map(fn (mixed $item): ?string => $this->text($item), $value), fn (?string $item): bool => $item !== null)) : [];
    }

    /** @param  list<string>  $list */
    private function sample(array &$list, string $item): void
    {
        if (count($list) < self::SAMPLE) {
            $list[] = $item;
        }
    }
}
