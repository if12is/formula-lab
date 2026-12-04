<?php

namespace App\Support\ReferenceData;

use App\Enums\ReferenceData\FrameLimitKind;
use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Support\CanonicalJson;
use App\Support\DTOs\ReferenceFileParse;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * E-03: reads the frame formulation snapshot (FrameFormulationSnapshot): the index page (the list of formulations by product category) and each
 * formulation page (ingredient classes with a maximum concentration). Nothing here knows a value: a number is taken from a cell only when the cell
 * is a plain decimal; "to 100" is the balance of the formula; anything else is kept as printed with no number. The basis is taken from the column
 * header only when the header states one in brackets ("(% w/w)"); otherwise it stays null (never assumed).
 */
final class FrameFormulationParser
{
    private const BASIS = '/\(\s*%\s*(w\/w|v\/v|w\/v)\s*\)/i';

    /**
     * @return list<array{category_code: string, category_name: string, code: string, name: string, path: string}>
     */
    public function parseIndex(string $html): array
    {
        $xpath = $this->xpath($html);
        $entries = [];

        foreach ($xpath->query("//div[contains(concat(' ', normalize-space(@class), ' '), ' govuk-accordion__section ')]") ?: [] as $section) {
            $category = $this->text($xpath->query('.//button', $section)?->item(0));

            foreach ($xpath->query('.//li/a[@href]', $section) ?: [] as $link) {
                /** @var DOMElement $link */
                $path = $link->getAttribute('href');

                if (preg_match('#^/frame_formulations/(\d+)/(\d+)/#', $path, $match) !== 1) {
                    continue;
                }

                $label = $this->text($link);
                $entries[] = [
                    'category_code' => $match[1],
                    'category_name' => $category,
                    'code' => $match[1].'.'.$match[2],
                    'name' => trim((string) preg_replace('/^\d+\.\d+\s*/', '', $label)),
                    'path' => $path,
                ];
            }
        }

        return $entries;
    }

    /** @throws ReferenceDataFormatException */
    public function parse(string $bundle, string $fileName, string $retrievedOn): ReferenceFileParse
    {
        $pages = FrameFormulationSnapshot::split($bundle);
        $indexPage = collect($pages)->firstWhere('kind', 'index');
        $formulationPages = array_values(array_filter($pages, fn (array $page): bool => $page['kind'] === 'formulation'));

        if ($indexPage === null || $formulationPages === []) {
            throw ReferenceDataFormatException::noRows($fileName);
        }

        $problems = [];
        $rows = [];
        $versions = [];
        $gaps = ['unreadable_value' => [], 'balance_rows' => 0, 'basis_not_stated' => [], 'formulation_without_rows' => [], 'formulations_listed' => 0, 'formulations_read' => 0, 'coverage_by_category' => []];
        $fetchedCodes = [];

        foreach ($formulationPages as $page) {
            $parsed = $this->parseFormulation($page['html'], $page['url'], $problems);

            if ($parsed === null) {
                continue;
            }

            $fetchedCodes[$parsed['code']] = true;
            $versions[$parsed['version']] = true;

            if ($parsed['rows'] === []) {
                $gaps['formulation_without_rows'][] = $parsed['code'];
            }

            foreach ($parsed['rows'] as $position => $row) {
                $kind = $this->kind($row['raw']);
                $basis = $this->basis($parsed['header']);
                $fields = [
                    'category_code' => $parsed['category_code'],
                    'category_name' => $parsed['category_name'],
                    'formulation_code' => $parsed['code'],
                    'formulation_name' => $parsed['name'],
                    'formulation_number_raw' => $parsed['number_raw'],
                    'position' => (string) ($position + 1),
                    'ingredient' => $row['ingredient'],
                    'examples' => $row['examples'],
                    'limit_kind' => $kind->value,
                    'max_percent' => $kind === FrameLimitKind::Max ? $row['raw'] : null,
                    'max_raw' => $row['raw'],
                    'max_header' => $parsed['header'],
                    'basis' => $basis,
                    'source_url' => $page['url'],
                    'document_version' => $parsed['version'] === '' ? null : $parsed['version'],
                    'retrieved_at' => $retrievedOn,
                ];
                $key = $parsed['code'].'|'.$row['ingredient'];

                if (isset($rows[$key])) {
                    $problems[] = "{$parsed['code']}: the ingredient class \"{$row['ingredient']}\" appears twice";

                    continue;
                }

                if ($kind === FrameLimitKind::Unreadable) {
                    $gaps['unreadable_value'][] = "{$parsed['code']} {$row['ingredient']}: \"{$row['raw']}\"";
                }
                if ($kind === FrameLimitKind::Balance) {
                    $gaps['balance_rows']++;
                }
                if ($basis === null && ! in_array($parsed['code'], $gaps['basis_not_stated'], true)) {
                    $gaps['basis_not_stated'][] = $parsed['code'];
                }

                $rows[$key] = ['key' => $key, 'label' => "{$parsed['code']} {$row['ingredient']}", 'hash' => CanonicalJson::hash($fields), 'fields' => $fields];
            }
        }

        if ($problems !== []) {
            throw ReferenceDataFormatException::invalidRows($fileName, $problems);
        }

        $coverage = $this->coverage($this->parseIndex($indexPage['html']), $fetchedCodes);
        $gaps['formulations_listed'] = $coverage['listed'];
        $gaps['formulations_read'] = $coverage['fetched'];
        $gaps['coverage_by_category'] = array_map(fn (array $category): string => implode('|', [$category['code'], $category['name'], $category['listed'], $category['fetched']]), $coverage['categories']);
        $versions = array_keys($versions);

        return new ReferenceFileParse($versions === [] ? null : 'frame formulation '.implode(', ', $versions), array_values($rows), $gaps);
    }

    /**
     * @param  list<array{category_code: string, category_name: string, code: string, name: string, path: string}>  $index
     * @param  array<string, true>  $fetched
     * @return array{listed: int, fetched: int, categories: list<array{code: string, name: string, listed: int, fetched: int}>}
     */
    private function coverage(array $index, array $fetched): array
    {
        $categories = [];

        foreach ($index as $entry) {
            $categories[$entry['category_code']] ??= ['code' => $entry['category_code'], 'name' => $entry['category_name'], 'listed' => 0, 'fetched' => 0];
            $categories[$entry['category_code']]['listed']++;
            $categories[$entry['category_code']]['fetched'] += isset($fetched[$entry['code']]) ? 1 : 0;
        }

        return ['listed' => count($index), 'fetched' => count($fetched), 'categories' => array_values($categories)];
    }

    /**
     * @param  list<string>  $problems
     * @return array{code: string, category_code: string, category_name: string, name: string, number_raw: string, version: string, header: string, rows: list<array{ingredient: string, examples: string|null, raw: string}>}|null
     */
    private function parseFormulation(string $html, string $url, array &$problems): ?array
    {
        $xpath = $this->xpath($html);
        $name = $this->text($xpath->query('//h1')?->item(0));
        $category = $this->metaValue($xpath, 'Product category');
        $number = $this->metaValue($xpath, 'Frame formulation number');
        $headers = $xpath->query('//table//thead//th');

        if (preg_match('/^(\d+)\.(\d+)(?:\s*-\s*(\S+))?$/', $number, $match) !== 1 || $name === '' || $category === '' || $headers === false || $headers->length < 2) {
            $problems[] = "{$url}: the page does not have the formulation name, product category, number and a two-column table";

            return null;
        }

        $rows = [];

        foreach ($xpath->query('//table//tbody/tr') ?: [] as $tr) {
            $cells = $xpath->query('./td', $tr);

            if ($cells === false || $cells->length < 2) {
                $problems[] = "{$url}: a table row does not have an ingredient and a maximum";

                continue;
            }

            $first = $cells->item(0);
            $ingredient = $this->ownText($first);
            $examples = $this->text($xpath->query('.//span', $first)?->item(0));
            $examples = trim((string) preg_replace('/^Examples:\s*/i', '', $examples));

            if ($ingredient === '') {
                $problems[] = "{$url}: a table row has an empty ingredient class";

                continue;
            }

            $rows[] = ['ingredient' => $ingredient, 'examples' => $examples === '' ? null : $examples, 'raw' => $this->text($cells->item(1))];
        }

        return [
            'code' => $match[1].'.'.$match[2],
            'category_code' => $match[1],
            'category_name' => $category,
            'name' => $name,
            'number_raw' => $number,
            'version' => $match[3] ?? '',
            'header' => $this->text($headers->item(1)),
            'rows' => $rows,
        ];
    }

    private function kind(string $raw): FrameLimitKind
    {
        return match (true) {
            preg_match('/^\d+(?:\.\d+)?$/', $raw) === 1 => FrameLimitKind::Max,
            preg_match('/^to\s*100$/i', $raw) === 1 => FrameLimitKind::Balance,
            default => FrameLimitKind::Unreadable,
        };
    }

    private function basis(string $header): ?string
    {
        return preg_match(self::BASIS, $header, $match) === 1 ? strtolower($match[1]) : null;
    }

    private function metaValue(DOMXPath $xpath, string $label): string
    {
        $dd = $xpath->query("//dt[contains(normalize-space(.), '{$label}')]/following-sibling::dd[1]")?->item(0);

        return $this->text($dd);
    }

    private function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($document);
    }

    private function text(?DOMNode $node): string
    {
        return $node === null ? '' : $this->clean($node->textContent);
    }

    /** The text of a cell without its nested elements (the "Examples:" line is a span inside the cell). */
    private function ownText(?DOMNode $node): string
    {
        $text = '';

        foreach ($node?->childNodes ?? [] as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $text .= $child->textContent;
            }
        }

        return $this->clean($text);
    }

    private function clean(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $text)));
    }
}
