<?php

namespace App\Support\ReferenceWatch;

/**
 * The watch of IFRA's standards documentation page: which amendments the page names ("51st Amendment", links such as ifra-52nd-amendment-...), and the amendment
 * documents it links. A new amendment (the 52nd, for instance) appears as a new number, so the fingerprint changes and the screen can say which number was added.
 * The text around the links is not compared (IFRA edits it often). It reads names; it never reads a limit, and nothing is imported from it.
 */
final class IfraAmendmentsExtractor implements WatchExtractor
{
    public function extract(string $html): array
    {
        preg_match_all('/\b(\d{1,3})(?:st|nd|rd|th)[\s-]+amendment\b/i', rawurldecode(html_entity_decode($html)), $named);
        $amendments = array_values(array_unique(array_map('intval', $named[1])));
        sort($amendments);

        preg_match_all('#/(ifra-\d{1,3}(?:st|nd|rd|th)-amendment[^"\'\s<>/?]*\.(?:pdf|xlsx|zip))#i', html_entity_decode($html), $files);
        $documents = array_values(array_unique(array_map('strtolower', $files[1])));
        sort($documents);

        return [
            'hash' => hash('sha256', json_encode(['amendments' => $amendments, 'documents' => $documents], JSON_THROW_ON_ERROR)),
            'summary' => ['kind' => 'ifra_amendments', 'amendments' => $amendments, 'latest' => $amendments === [] ? null : max($amendments), 'documents' => count($documents)],
        ];
    }

    public function diff(array $previous, array $current): array
    {
        $before = (array) ($previous['amendments'] ?? []);
        $after = (array) ($current['amendments'] ?? []);

        return [
            'added_amendments' => array_values(array_diff($after, $before)),
            'removed_amendments' => array_values(array_diff($before, $after)),
            'documents_before' => $previous['documents'] ?? null,
            'documents_after' => $current['documents'] ?? null,
        ];
    }
}
