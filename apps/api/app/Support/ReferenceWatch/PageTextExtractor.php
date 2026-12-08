<?php

namespace App\Support\ReferenceWatch;

use DOMDocument;
use DOMXPath;

/**
 * The generic watch of a page: the visible text of its main area (scripts, styles, navigation, header, footer and forms removed, whitespace collapsed). The page's
 * markup, scripts and tracking identifiers are not compared, so only a change a reader would see changes the fingerprint. A wording change of any kind counts: the
 * screen can say that the text changed and how long it is, not what it means; a person reads the page.
 */
final class PageTextExtractor implements WatchExtractor
{
    public function extract(string $html): array
    {
        $text = $this->visibleText($html);

        return ['hash' => hash('sha256', $text), 'summary' => ['kind' => 'page_text', 'text_length' => mb_strlen($text), 'title' => $this->title($html)]];
    }

    public function diff(array $previous, array $current): array
    {
        return ['length_before' => $previous['text_length'] ?? null, 'length_after' => $current['text_length'] ?? null];
    }

    private function visibleText(string $html): string
    {
        $document = $this->load($html);
        $xpath = new DOMXPath($document);
        foreach ($xpath->query('//script|//style|//noscript|//nav|//header|//footer|//form|//svg|//iframe|//comment()') ?: [] as $node) {
            $node->parentNode?->removeChild($node);
        }
        $main = $xpath->query('//main')?->item(0) ?? $document->getElementsByTagName('body')->item(0);

        return trim((string) preg_replace('/\s+/u', ' ', (string) $main?->textContent));
    }

    private function title(string $html): ?string
    {
        $title = trim((string) preg_replace('/\s+/u', ' ', (string) $this->load($html)->getElementsByTagName('title')->item(0)?->textContent));

        return $title === '' ? null : mb_substr($title, 0, 200);
    }

    private function load(string $html): DOMDocument
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $document;
    }
}
