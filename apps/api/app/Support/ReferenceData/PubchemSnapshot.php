<?php

namespace App\Support\ReferenceData;

/**
 * The raw file of the PubChem import (E-04): for each CAS number looked up, the property rows exactly as PUG REST sent them and, per compound found,
 * whether the CAS number is among that compound's synonyms (the full synonym lists run to thousands of names and are not kept). Entries are sorted by CAS
 * and the file carries no date, so the same answers always give the same SHA-256 and the import can be repeated offline with `--file=`.
 */
final class PubchemSnapshot
{
    public const FORMAT = 'fl-pubchem-snapshot';

    public const VERSION = 1;

    /**
     * @param  list<array{cas: string, properties: list<array<string, mixed>>|null, synonym_match: array<string, bool>}>  $entries  `properties` is null when PubChem has no compound by that name.
     */
    public static function build(array $entries): string
    {
        usort($entries, fn (array $a, array $b): int => strcmp($a['cas'], $b['cas']));

        return json_encode(['format' => self::FORMAT, 'version' => self::VERSION, 'entries' => $entries], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n";
    }

    /** @return list<array{cas: string, properties: list<array<string, mixed>>|null, synonym_match: array<string, bool>}>|null Null when the text is not a snapshot of this format. */
    public static function read(string $text): ?array
    {
        $data = json_decode(ltrim($text, "\xEF\xBB\xBF"), true);

        if (! is_array($data) || ($data['format'] ?? null) !== self::FORMAT || ! is_array($data['entries'] ?? null)) {
            return null;
        }

        return array_values(array_filter($data['entries'], fn (mixed $entry): bool => is_array($entry) && is_string($entry['cas'] ?? null)));
    }
}
