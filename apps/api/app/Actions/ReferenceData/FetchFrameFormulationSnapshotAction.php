<?php

namespace App\Actions\ReferenceData;

use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Support\ReferenceData\FrameFormulationParser;
use App\Support\ReferenceData\FrameFormulationSnapshot;
use App\Support\Security\GuardedHttp;
use Illuminate\Http\Client\ConnectionException;

/**
 * Reads the public frame formulation pages (the index, then every formulation of the requested product categories, one request at a time with a
 * pause between them) and writes the snapshot file (FrameFormulationSnapshot) the importer hashes, stores and parses. Only the categories asked for
 * are fetched; the others stay in the index, which the quality report turns into coverage.
 */
final class FetchFrameFormulationSnapshotAction
{
    public function __construct(private FrameFormulationParser $parser) {}

    /**
     * @param  list<string>  $categories  Category codes (the number before the dot), e.g. ["1", "10"].
     *
     * @throws ReferenceDataFormatException
     */
    public function __invoke(string $targetPath, array $categories): void
    {
        $base = rtrim((string) config('reference_data.frame_formulations.base_url'), '/');
        $indexUrl = $base.(string) config('reference_data.frame_formulations.index_path');
        $indexMain = $this->main($indexUrl);
        $index = $this->parser->parseIndex($indexMain);

        if ($index === []) {
            throw ReferenceDataFormatException::unexpectedContent($indexUrl, 'a list of /frame_formulations/<category>/<number>/ links');
        }

        $wanted = array_values(array_filter($index, fn (array $entry): bool => in_array($entry['category_code'], $categories, true)));

        if ($wanted === []) {
            throw ReferenceDataFormatException::noRows($indexUrl);
        }

        usort($wanted, fn (array $a, array $b): int => version_compare($a['code'], $b['code']));
        $pages = [['kind' => 'index', 'url' => $indexUrl, 'html' => $indexMain]];

        foreach ($wanted as $position => $entry) {
            if ($position > 0) {
                usleep((int) config('reference_data.frame_formulations.delay_ms') * 1000);
            }

            $url = $base.$entry['path'];
            $pages[] = ['kind' => 'formulation', 'url' => $url, 'html' => $this->main($url)];
        }

        file_put_contents($targetPath, FrameFormulationSnapshot::build($pages));
    }

    /** @throws ReferenceDataFormatException */
    private function main(string $url): string
    {
        $http = config('reference_data.http');

        try {
            $response = GuardedHttp::referenceData()->withUserAgent($http['user_agent'])->timeout($http['timeout_seconds'])->retry($http['retries'], $http['retry_sleep_ms'], throw: false)->get($url);
        } catch (ConnectionException $exception) {
            throw ReferenceDataFormatException::downloadFailed($url, $exception->getMessage());
        }

        if (! $response->successful()) {
            throw ReferenceDataFormatException::downloadFailed($url, 'HTTP '.$response->status());
        }

        $main = FrameFormulationSnapshot::mainElement($response->body());

        if ($main === null) {
            throw ReferenceDataFormatException::unexpectedContent($url, '<main>');
        }

        return $main;
    }
}
