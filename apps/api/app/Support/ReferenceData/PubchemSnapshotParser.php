<?php

namespace App\Support\ReferenceData;

use App\Enums\ReferenceData\PubchemLookupStatus;
use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Support\CanonicalJson;
use App\Support\Clock\Clock;
use App\Support\DTOs\ReferenceFileParse;

/**
 * E-04: turns the PubChem snapshot into one row per CAS number. A CAS is `found` only when exactly one compound answers to it AND that compound's synonym
 * list names the CAS (a name search can match a different compound). Several such compounds make it `ambiguous`, none `unverified`, no compound at all
 * `not_found`; for those no value is taken, the candidates are listed for a person. Nothing is invented: a property PubChem does not send stays null.
 */
final class PubchemSnapshotParser
{
    private const SAMPLE = 30;

    public function __construct(private Clock $clock) {}

    /** @throws ReferenceDataFormatException */
    public function parse(string $text, string $fileName): ReferenceFileParse
    {
        $entries = PubchemSnapshot::read($text);

        if ($entries === null) {
            throw ReferenceDataFormatException::unexpectedContent($fileName, PubchemSnapshot::FORMAT);
        }

        if ($entries === []) {
            throw ReferenceDataFormatException::noRows($fileName);
        }

        $rows = [];
        $gaps = ['looked_up' => count($entries), 'found' => 0, 'not_found' => [], 'ambiguous' => [], 'unverified' => [], 'invalid_checksum' => [], 'no_formula' => [], 'no_molecular_weight' => [], 'duplicate_cas' => 0];
        $today = $this->clock->now()->toDateString();
        $baseUrl = rtrim((string) config('reference_data.pubchem.base_url'), '/');

        foreach ($entries as $entry) {
            $cas = trim($entry['cas']);

            if (isset($rows[$cas])) {
                $gaps['duplicate_cas']++;

                continue;
            }

            if (! CasNumbers::checksumHolds($cas)) {
                $this->sample($gaps['invalid_checksum'], $cas);
            }

            $fields = $this->fields($cas, $entry, $baseUrl);
            $status = $fields['lookup_status'];

            if ($status === PubchemLookupStatus::Found->value) {
                $gaps['found']++;
                $fields['molecular_formula'] === null && $this->sample($gaps['no_formula'], $cas);
                $fields['molecular_weight'] === null && $this->sample($gaps['no_molecular_weight'], $cas);
            } else {
                $this->sample($gaps[$status], $cas);
            }

            $rows[$cas] = [
                'key' => $cas,
                'label' => $fields['title'] === null ? $cas : "{$cas} {$fields['title']}",
                'hash' => CanonicalJson::hash(array_map(fn (mixed $value): mixed => is_int($value) ? (string) $value : $value, $fields)),
                'fields' => $fields + ['retrieved_at' => $today],
            ];
        }

        return new ReferenceFileParse(null, array_values($rows), $gaps);
    }

    /**
     * @param  array{cas: string, properties: list<array<string, mixed>>|null, synonym_match: array<string, bool>}  $entry
     * @return array<string, mixed>
     */
    private function fields(string $cas, array $entry, string $baseUrl): array
    {
        $candidates = array_map(fn (array $row): array => [
            'cid' => (string) ($row['CID'] ?? ''),
            'title' => $this->text($row['Title'] ?? null),
            'molecular_formula' => $this->text($row['MolecularFormula'] ?? null),
            'molecular_weight' => $this->weight($row['MolecularWeight'] ?? null),
            'iupac_name' => $this->text($row['IUPACName'] ?? null),
            'names_the_cas' => ($entry['synonym_match'][(string) ($row['CID'] ?? '')] ?? false) === true,
        ], $entry['properties'] ?? []);
        $verified = array_values(array_filter($candidates, fn (array $candidate): bool => $candidate['names_the_cas'] && $candidate['cid'] !== ''));

        $status = match (true) {
            $entry['properties'] === null => PubchemLookupStatus::NotFound,
            count($verified) === 1 => PubchemLookupStatus::Found,
            count($verified) > 1 => PubchemLookupStatus::Ambiguous,
            default => PubchemLookupStatus::Unverified,
        };
        $chosen = $status === PubchemLookupStatus::Found ? $verified[0] : null;

        return [
            'cas' => $cas,
            'lookup_status' => $status->value,
            'cid' => $chosen === null ? null : (int) $chosen['cid'],
            'molecular_formula' => $chosen['molecular_formula'] ?? null,
            'molecular_weight' => $chosen['molecular_weight'] ?? null,
            'iupac_name' => $chosen['iupac_name'] ?? null,
            'title' => $chosen['title'] ?? null,
            // Only the compounds worth a person's look: none for a clean match, every answer otherwise.
            'candidates' => $status === PubchemLookupStatus::Found ? [] : $candidates,
            'source_url' => $chosen === null
                ? "{$baseUrl}/compound/name/".rawurlencode($cas).'/property/'.implode(',', (array) config('reference_data.pubchem.properties')).'/JSON'
                : str_replace('{cid}', $chosen['cid'], (string) config('reference_data.pubchem.compound_url')),
        ];
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function weight(mixed $value): ?string
    {
        return is_string($value) || is_int($value) ? DecimalText::normalise((string) $value) : null;
    }

    /** @param  list<string>  $list */
    private function sample(array &$list, string $item): void
    {
        if (count($list) < self::SAMPLE) {
            $list[] = $item;
        }
    }
}
