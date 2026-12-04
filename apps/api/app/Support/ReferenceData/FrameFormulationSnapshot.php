<?php

namespace App\Support\ReferenceData;

/**
 * The raw file of the frame formulation import: the `<main>` element of the index page and of every formulation page that was read, each under a
 * marker line carrying the page's address, exactly as the service sent them. Only `<main>` is kept because the rest of a page (cookie form,
 * CSRF token) changes on every request, which would make every download look new; the content itself is stable, so the file's SHA-256 is too.
 * The file is what the import stores by hash, so an import can be repeated offline with `--file=`.
 */
final class FrameFormulationSnapshot
{
    public const HEADER = '<!-- FL-FRAME-SNAPSHOT v1 -->';

    /**
     * @param  list<array{kind: string, url: string, html: string}>  $pages  `kind` is "index" or "formulation".
     */
    public static function build(array $pages): string
    {
        $out = self::HEADER."\n";

        foreach ($pages as $page) {
            $out .= '<!-- FL-PAGE '.$page['kind'].' url="'.str_replace('"', '%22', $page['url']).'" -->'."\n".trim($page['html'])."\n";
        }

        return $out;
    }

    /**
     * @return list<array{kind: string, url: string, html: string}>
     */
    public static function split(string $bundle): array
    {
        if (! str_starts_with(ltrim($bundle, "\xEF\xBB\xBF"), self::HEADER)) {
            return [];
        }

        $parts = preg_split('/^<!-- FL-PAGE (index|formulation) url="([^"]*)" -->\n/m', $bundle, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
        array_shift($parts);
        $pages = [];

        for ($i = 0; $i + 2 < count($parts); $i += 3) {
            $pages[] = ['kind' => $parts[$i], 'url' => $parts[$i + 1], 'html' => trim($parts[$i + 2])];
        }

        return $pages;
    }

    /** The `<main>...</main>` element of a page as the service sent it, or null when the page has none. */
    public static function mainElement(string $html): ?string
    {
        $start = stripos($html, '<main');
        $end = strripos($html, '</main>');

        return $start === false || $end === false || $end < $start ? null : substr($html, $start, $end + 7 - $start);
    }
}
