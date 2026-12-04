<?php

namespace App\Support\ReferenceData;

use App\Enums\ReferenceData\IfraLimitKind;
use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Support\CanonicalJson;
use App\Support\DTOs\ReferenceFileParse;

/**
 * Reads the IFRA "Standards Overview" sheet of an amendment (one row per standard: name, CAS numbers, type, amendment, and the maximum
 * acceptable concentration per product category). The sheet itself says the individual standards prevail over it, so every row keeps the
 * address of its own standard. Columns are found by header text; a category cell is classified, and a number is read only from a
 * plain decimal ("0,10" and "0.4" alike). "No restriction", "See Notebox" and qualified cells (a marker substance, "Prohibited") stay words.
 */
final class IfraOverviewParser
{
    private const TEXT_COLUMNS = [
        'key' => 'standard_key',
        'amendment number' => 'amendment',
        'year of previous publication' => 'previous_publication_years',
        'year of last publication' => 'last_publication_year',
        'implementation deadline for existing creations' => 'implementation_existing',
        'implementation deadline for new creations' => 'implementation_new',
        'name of the ifra standard' => 'name',
        'cas numbers' => 'cas_raw',
        'cas numbers (comment)' => 'cas_comment',
        'synonyms' => 'synonyms',
        'ifra standard type' => 'type_raw',
        'intrinsic property driving the risk management measure' => 'intrinsic_property',
        'flavor use consideration' => 'flavour_note',
        'prohibited fragrance ingredients: notes' => 'prohibition_notes',
        'restricted ingredients due to phototoxicity considerations: notes' => 'phototoxicity_note',
        'restricted ingredients: notes' => 'restriction_notes',
        'specified ingredients: notes' => 'specification_notes',
        'contributions from other sources' => 'contributions_other_sources',
        'contributions from other sources: notes' => 'contributions_notes',
    ];

    /** @var list<string> The categories of the 51st amendment's table, in the sheet's own order. */
    public const CATEGORY_CODES = ['1', '2', '3', '4', '5A', '5B', '5C', '5D', '6', '7A', '7B', '8', '9', '10A', '10B', '11A', '11B', '12'];

    /**
     * @param  list<array<int, string>>  $rows  From XlsxSheetReader.
     *
     * @throws ReferenceDataFormatException
     */
    public function parse(array $rows, string $fileName, string $amendmentLabel): ReferenceFileParse
    {
        $headerAt = null;

        foreach ($rows as $index => $row) {
            if (mb_strtolower(trim($row[0] ?? '')) === 'key') {
                $headerAt = $index;
                break;
            }
        }

        if ($headerAt === null) {
            throw ReferenceDataFormatException::missingHeader($fileName, 'Key');
        }

        $textMap = [];
        $categoryMap = [];

        foreach ($rows[$headerAt] as $column => $header) {
            $normal = mb_strtolower(trim($header));

            if (isset(self::TEXT_COLUMNS[$normal])) {
                $textMap[$column] = self::TEXT_COLUMNS[$normal];
            } elseif (preg_match('/^category\s+(\d+[A-D]?)\s*\(%\)$/i', trim($header), $match) === 1) {
                $categoryMap[strtoupper($match[1])] = $column;
            }
        }

        foreach (['standard_key', 'name'] as $required) {
            if (! in_array($required, $textMap, true)) {
                throw ReferenceDataFormatException::missingHeader($fileName, $required);
            }
        }

        $missingCategories = array_values(array_diff(self::CATEGORY_CODES, array_keys($categoryMap)));
        $gaps = ['missing_category_columns' => $missingCategories, 'qualified_cells' => [], 'notebox_cells' => 0, 'no_cas' => [], 'invalid_cas_checksum' => [], 'malformed_rows' => [], 'duplicate_keys' => []];
        $parsed = [];
        $seen = [];

        foreach (array_slice($rows, $headerAt + 1, null, true) as $line => $row) {
            $fields = [];

            foreach ($textMap as $column => $field) {
                $value = isset($row[$column]) ? trim(str_replace("\r\n", "\n", $row[$column])) : '';
                $fields[$field] = $value === '' ? null : $value;
            }

            $key = $fields['standard_key'] ?? '';

            if (preg_match('/^IFRA_STD_\d+$/', $key) !== 1) {
                $gaps['malformed_rows'][] = $line + 1;

                continue;
            }

            if (isset($seen[$key])) {
                $gaps['duplicate_keys'][] = $key;

                continue;
            }

            $seen[$key] = true;
            $cas = CasNumbers::read($fields['cas_raw'] ?? null);

            if ($cas['numbers'] === []) {
                $gaps['no_cas'][] = $key;
            }

            foreach ($cas['invalid_checksums'] as $number) {
                $gaps['invalid_cas_checksum'][] = "{$key} {$number}";
            }

            $limits = [];

            foreach ($categoryMap as $code => $column) {
                $limit = $this->classify($row[$column] ?? null);
                $limits[$code] = $limit;

                if ($limit['kind'] === IfraLimitKind::Qualified->value) {
                    $gaps['qualified_cells'][] = "{$key} category {$code}: {$limit['raw_text']}";
                } elseif ($limit['kind'] === IfraLimitKind::SeeNotebox->value) {
                    $gaps['notebox_cells']++;
                }
            }

            $types = array_values(array_filter(array_map('strtolower', explode('_', (string) ($fields['type_raw'] ?? '')))));
            unset($fields['cas_raw']);
            $fields['amendment'] = isset($fields['amendment']) && ctype_digit($fields['amendment']) ? $fields['amendment'] : null;
            $hashed = $fields + ['cas_numbers' => $cas['numbers'], 'types' => $types, 'limits' => array_map(fn (array $limit): string => $limit['kind'].'|'.($limit['limit_percent'] ?? '').'|'.($limit['raw_text'] ?? ''), $limits)];

            $parsed[] = [
                'key' => $key,
                'label' => $key.' '.mb_substr((string) $fields['name'], 0, 80),
                'hash' => hash('sha256', CanonicalJson::encode($hashed)),
                'fields' => $fields + ['cas_numbers' => $cas['numbers'], 'types' => $types, 'limits' => $limits],
            ];
        }

        if ($parsed === []) {
            throw ReferenceDataFormatException::noRows($fileName);
        }

        return new ReferenceFileParse($amendmentLabel, $parsed, $gaps);
    }

    /** @return array{kind: string, limit_percent: string|null, raw_text: string|null} */
    public function classify(?string $cell): array
    {
        $text = $cell === null ? '' : trim($cell);

        if ($text === '') {
            return ['kind' => IfraLimitKind::NotStated->value, 'limit_percent' => null, 'raw_text' => null];
        }

        if (preg_match('/^no restriction$/i', $text) === 1) {
            return ['kind' => IfraLimitKind::NoRestriction->value, 'limit_percent' => null, 'raw_text' => $text];
        }

        if (preg_match('/^see notebox$/i', $text) === 1) {
            return ['kind' => IfraLimitKind::SeeNotebox->value, 'limit_percent' => null, 'raw_text' => $text];
        }

        $number = DecimalText::normalise($text);

        if ($number !== null) {
            return ['kind' => IfraLimitKind::Limit->value, 'limit_percent' => $number, 'raw_text' => null];
        }

        if (preg_match('/\(\s*prohibited\s*\)/i', $text) === 1) {
            return ['kind' => IfraLimitKind::Prohibited->value, 'limit_percent' => null, 'raw_text' => $text];
        }

        return ['kind' => IfraLimitKind::Qualified->value, 'limit_percent' => null, 'raw_text' => $text];
    }
}
