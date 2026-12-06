<?php

namespace App\Support\ReferenceData;

use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Support\CanonicalJson;
use App\Support\Clock\Clock;
use App\Support\DTOs\ReferenceFileParse;
use Carbon\CarbonImmutable;

/**
 * E-09: reads the Open Beauty Facts product dump (JSON Lines, plain or gzip) and keeps the products whose `countries_tags` name the configured country.
 * Each kept product carries its ingredients in the order the dump lists them: the `ingredients` array (sorted by `rank` when every entry has one), else
 * `ingredients_tags`. Nothing is invented: a field the dump does not give stays null, a product without ingredients is kept with an empty list and
 * counted as a gap. The hash of a row covers everything stored for it (the ingredients too) but not the day it was read.
 */
final class ObfDumpParser
{
    private const SAMPLE = 20;

    public function __construct(private Clock $clock) {}

    /**
     * @return ReferenceFileParse Rows carry `fields` (the product columns) and `ingredients` (list of {position, name, tag}).
     *
     * @throws ReferenceDataFormatException
     */
    public function parse(string $path, string $fileName): ReferenceFileParse
    {
        $handle = @fopen('compress.zlib://'.$path, 'rb');

        if ($handle === false) {
            throw ReferenceDataFormatException::notAFile($path);
        }

        $country = (string) config('reference_data.obf.country_tag');
        $today = $this->clock->now()->toDateString();
        $rows = [];
        $gaps = ['lines_read' => 0, 'other_countries' => 0, 'no_code' => 0, 'unreadable_lines' => 0, 'unreadable_samples' => [], 'duplicate_code' => 0, 'no_name' => [], 'no_brand' => 0, 'no_category' => 0, 'no_ingredients' => []];
        $line = 0;

        try {
            while (($text = fgets($handle)) !== false) {
                $line++;

                if (trim($text) === '') {
                    continue;
                }

                $gaps['lines_read']++;
                $product = json_decode($text, true);

                if (! is_array($product)) {
                    $gaps['unreadable_lines']++;
                    $this->sample($gaps['unreadable_samples'], "line {$line}");

                    continue;
                }

                if (! in_array($country, $this->strings($product['countries_tags'] ?? []), true)) {
                    $gaps['other_countries']++;

                    continue;
                }

                $this->add($rows, $gaps, $product, $today);
            }
        } finally {
            fclose($handle);
        }

        if ($gaps['lines_read'] === 0 || $gaps['unreadable_lines'] === $gaps['lines_read']) {
            throw ReferenceDataFormatException::noRows($fileName);
        }

        return new ReferenceFileParse(null, array_values($rows), $gaps);
    }

    /**
     * @param  array<string, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $gaps
     * @param  array<string, mixed>  $product
     */
    private function add(array &$rows, array &$gaps, array $product, string $today): void
    {
        $code = isset($product['code']) && (is_string($product['code']) || is_int($product['code'])) ? trim((string) $product['code']) : '';

        if ($code === '' || mb_strlen($code) > 40) {
            $gaps['no_code']++;

            return;
        }

        if (isset($rows[$code])) {
            $gaps['duplicate_code']++;

            return;
        }

        $name = $this->text($product['product_name'] ?? null);
        $brandsRaw = $this->text($product['brands'] ?? null);
        $brand = $brandsRaw === null ? null : $this->text(explode(',', $brandsRaw)[0]);
        $categories = $this->strings($product['categories_tags'] ?? []);
        $ingredients = $this->ingredients($product);

        if ($name === null) {
            $this->sample($gaps['no_name'], $code);
        }
        if ($brand === null) {
            $gaps['no_brand']++;
        }
        if ($categories === []) {
            $gaps['no_category']++;
        }
        if ($ingredients === []) {
            $this->sample($gaps['no_ingredients'], $code);
        }

        $fields = [
            'code' => $code,
            'name' => $name,
            'brand' => $brand,
            'brands_raw' => $brandsRaw,
            // The last category tag is the most specific one in the dump's own ordering.
            'category' => $categories === [] ? null : mb_substr($categories[count($categories) - 1], 0, 200),
            'categories' => $categories,
            'countries' => $this->strings($product['countries_tags']),
            'ingredients_text' => $this->text($product['ingredients_text'] ?? null),
            'ingredient_count' => count($ingredients),
            'source_url' => str_replace('{code}', rawurlencode($code), (string) config('reference_data.obf.product_url')),
            'source_modified_on' => $this->day($product['last_modified_t'] ?? null),
        ];

        $rows[$code] = [
            'key' => $code,
            'label' => $name === null ? $code : "{$code} {$name}",
            // Canonical JSON takes no numbers: counts and positions travel as decimal strings.
            'hash' => CanonicalJson::hash(array_map(fn (mixed $value): mixed => is_int($value) ? (string) $value : $value, $fields) + ['ingredients' => array_map(fn (array $item): array => ['position' => (string) $item['position']] + $item, $ingredients)]),
            'fields' => $fields + ['retrieved_at' => $today],
            'ingredients' => $ingredients,
        ];
    }

    /** @return list<array{position: int, name: string, tag: string|null}> */
    private function ingredients(array $product): array
    {
        $entries = [];

        foreach (is_array($product['ingredients'] ?? null) ? $product['ingredients'] : [] as $index => $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $tag = $this->text($entry['id'] ?? null);
            $name = $this->text($entry['text'] ?? null) ?? $tag;

            if ($name !== null) {
                $entries[] = ['order' => is_int($entry['rank'] ?? null) ? $entry['rank'] : null, 'index' => $index, 'name' => $name, 'tag' => $tag === null ? null : mb_substr($tag, 0, 200)];
            }
        }

        if ($entries === []) {
            foreach ($this->strings($product['ingredients_tags'] ?? []) as $index => $tag) {
                $entries[] = ['order' => null, 'index' => $index, 'name' => $tag, 'tag' => mb_substr($tag, 0, 200)];
            }
        }

        if ($entries !== [] && ! in_array(null, array_column($entries, 'order'), true)) {
            usort($entries, fn (array $a, array $b): int => [$a['order'], $a['index']] <=> [$b['order'], $b['index']]);
        }

        return array_map(fn (array $entry, int $position): array => ['position' => $position + 1, 'name' => $entry['name'], 'tag' => $entry['tag']], $entries, array_keys($entries));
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

    private function day(mixed $seconds): ?string
    {
        return is_int($seconds) && $seconds > 0 ? CarbonImmutable::createFromTimestampUTC($seconds)->toDateString() : null;
    }

    /** @param  list<string>  $list */
    private function sample(array &$list, string $item): void
    {
        if (count($list) < self::SAMPLE) {
            $list[] = $item;
        }
    }
}
