<?php

namespace App\Support\ReferenceData;

use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Support\DTOs\IfraGuidanceParse;

/**
 * Reads the category tables of the IFRA "Guidance for the use of the IFRA Standards" from its PDF text.
 *  - Table 11 (layout text): a line "Category <n>   <wording>" opens each of the 12 category groups with the guidance's own wording.
 *  - Table 12 (raw text): "<product type> ... Category <code>", sorted alphabetically; a product type may wrap over several lines and the
 *    category code ends its row. Page headers and footers inside the table are skipped; the table ends at the next numbered section.
 * The product-type wording is kept exactly as printed (only line breaks become spaces).
 */
final class IfraGuidanceParser
{
    private const TABLE_11 = 'Table 11: List of IFRA categories and subcategories with corresponding product';

    private const TABLE_12 = 'Table 12: IFRA categories and subcategories arranged alphabetically by product type.';

    /** @throws ReferenceDataFormatException */
    public function parse(string $layoutText, string $rawText, string $fileName): IfraGuidanceParse
    {
        $descriptions = $this->groupDescriptions($layoutText);
        $productTypes = $this->productTypes($rawText);

        if ($productTypes === []) {
            throw ReferenceDataFormatException::noRows($fileName);
        }

        $codes = array_values(array_unique(array_column($productTypes, 'category_code')));
        $groups = array_map(strval(...), array_keys($descriptions));

        foreach ($groups as $group) {
            if (! in_array($group, array_map(fn (string $code): string => (string) (int) $code, $codes), true)) {
                $codes[] = $group;
            }
        }

        usort($codes, fn (string $a, string $b): int => [(int) $a, $a] <=> [(int) $b, $b]);
        $categories = [];

        foreach ($codes as $position => $code) {
            $group = (string) (int) $code;
            $categories[] = ['code' => $code, 'group_code' => $group, 'position' => $position + 1, 'description' => $descriptions[$group] ?? null];
        }

        $gaps = [
            'groups_without_wording' => array_values(array_filter(array_unique(array_map(fn (array $category): string => $category['group_code'], $categories)), fn (string $group): bool => ! isset($descriptions[$group]))),
            'groups_found' => count($descriptions),
            'product_types_found' => count($productTypes),
            'categories_found' => count($categories),
        ];

        return new IfraGuidanceParse($categories, $productTypes, $gaps);
    }

    /** @return array<string, string> Group number => the guidance's wording. */
    private function groupDescriptions(string $layoutText): array
    {
        $lines = preg_split('/\R/', $layoutText) ?: [];
        $started = false;
        $descriptions = [];

        foreach ($lines as $line) {
            if (! $started) {
                // The contents page lists the table with dot leaders; the table itself starts at the line without them.
                $started = str_contains($line, self::TABLE_11) && ! str_contains($line, '....');

                continue;
            }

            if (str_contains($line, self::TABLE_12) && ! str_contains($line, '....')) {
                break;
            }

            if (preg_match('/^\s*Category (\d{1,2})\s{2,}(\S.*?)\s*$/', $line, $match) === 1 && ! isset($descriptions[$match[1]])) {
                $descriptions[$match[1]] = preg_replace('/\s+/', ' ', $match[2]) ?? $match[2];
            }
        }

        return $descriptions;
    }

    /** @return list<array{category_code: string, product_type: string, hash: string}> */
    private function productTypes(string $rawText): array
    {
        $lines = preg_split('/\R/', $rawText) ?: [];
        $started = false;
        $buffer = [];
        $rows = [];

        foreach ($lines as $line) {
            $line = trim($line);

            if (! $started) {
                $started = $line === self::TABLE_12;

                continue;
            }

            if ($rows !== [] && $buffer === [] && preg_match('/^\d+\.\d+/', $line) === 1) {
                break;
            }

            if ($line === '' || $line === 'Guidance for the use of the IFRA Standards' || preg_match('/^Page \d+ of \d+$/', $line) === 1 || $line === 'Product Type IFRA Category' || $line === self::TABLE_12) {
                continue;
            }

            if (preg_match('/^(.*?)\s*\bCategory (\d{1,2}[A-D]?)$/', $line, $match) === 1) {
                $text = trim(implode(' ', [...$buffer, $match[1]]));
                $buffer = [];

                if ($text !== '') {
                    $text = preg_replace('/\s+/', ' ', $text) ?? $text;
                    $rows[] = ['category_code' => $match[2], 'product_type' => $text, 'hash' => sha1($text)];
                }

                continue;
            }

            $buffer[] = $line;
        }

        return $rows;
    }
}
