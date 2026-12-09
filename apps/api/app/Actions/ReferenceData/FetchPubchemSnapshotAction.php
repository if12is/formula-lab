<?php

namespace App\Actions\ReferenceData;

use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Support\ReferenceData\PubchemSnapshot;
use App\Support\Security\GuardedHttp;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;

/**
 * E-04: looks each CAS number up in PubChem PUG REST, one request at a time with a pause between them (the usage policy allows 5 requests per second at
 * most), and writes the snapshot file (PubchemSnapshot) the importer hashes, stores and parses. Two requests per CAS: the properties of the compounds the
 * number names, then their synonyms to confirm the number really belongs to each. The generic user agent is used and nothing about the install is sent.
 */
final class FetchPubchemSnapshotAction
{
    private const ATTEMPTS = 4;

    /**
     * @param  list<string>  $cas
     *
     * @throws ReferenceDataFormatException
     */
    public function __invoke(string $targetPath, array $cas): void
    {
        $config = (array) config('reference_data.pubchem');
        $base = rtrim((string) $config['base_url'], '/');
        $properties = implode(',', (array) $config['properties']);
        $entries = [];

        foreach (array_values(array_unique($cas)) as $position => $number) {
            $name = rawurlencode($number);
            $propertyResponse = $this->get("{$base}/compound/name/{$name}/property/{$properties}/JSON", true);

            if ($propertyResponse === null) {
                $entries[] = ['cas' => $number, 'properties' => null, 'synonym_match' => []];

                continue;
            }

            $rows = $propertyResponse->json('PropertyTable.Properties');

            if (! is_array($rows)) {
                throw ReferenceDataFormatException::unexpectedContent("{$base}/compound/name/{$number}/property", 'PropertyTable.Properties');
            }

            $synonymResponse = $this->get("{$base}/compound/name/{$name}/synonyms/JSON", false);
            $match = [];

            foreach ((array) $synonymResponse?->json('InformationList.Information') as $information) {
                $match[(string) ($information['CID'] ?? '')] = in_array($number, array_map('strval', (array) ($information['Synonym'] ?? [])), true);
            }

            $entries[] = [
                'cas' => $number,
                'properties' => array_values(array_map(fn (array $row): array => $row, $rows)),
                'synonym_match' => $match,
            ];
        }

        file_put_contents($targetPath, PubchemSnapshot::build($entries));
    }

    /**
     * A GET with the pause the policy asks for, longer when the throttling header says the limit is near, and a back-off when PubChem answers 503 / 429.
     * Null when the answer is "not found" and that is allowed (the name matches no compound).
     *
     * @throws ReferenceDataFormatException
     */
    private function get(string $url, bool $notFoundIsAnswer): ?Response
    {
        $http = config('reference_data.http');
        $pause = (int) config('reference_data.pubchem.delay_ms');
        $failure = 'no answer';

        for ($attempt = 1; $attempt <= self::ATTEMPTS; $attempt++) {
            usleep($pause * 1000);

            try {
                $response = GuardedHttp::referenceData()->withUserAgent($http['user_agent'])->timeout($http['timeout_seconds'])->get($url);
            } catch (ConnectionException $exception) {
                $failure = $exception->getMessage();
                usleep($attempt * (int) config('reference_data.pubchem.retry_backoff_ms') * 1000);

                continue;
            }

            $this->slowDownWhenNear($response);

            if ($response->successful()) {
                return $response;
            }

            if ($response->status() === 404 && $notFoundIsAnswer) {
                return null;
            }

            $failure = 'HTTP '.$response->status();

            if (! in_array($response->status(), [429, 500, 502, 503, 504], true)) {
                break;
            }

            usleep($attempt * (int) config('reference_data.pubchem.retry_backoff_ms') * 1000);
        }

        throw ReferenceDataFormatException::downloadFailed($url, $failure);
    }

    private function slowDownWhenNear(Response $response): void
    {
        $header = (string) $response->header('X-Throttling-Control');

        foreach ((array) config('reference_data.pubchem.throttle_pause_ms') as $colour => $milliseconds) {
            if (str_contains($header, "Request Count status: {$colour}") || str_contains($header, "Request Time status: {$colour}")) {
                usleep((int) $milliseconds * 1000);
            }
        }
    }
}
