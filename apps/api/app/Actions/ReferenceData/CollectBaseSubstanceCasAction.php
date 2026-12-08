<?php

namespace App\Actions\ReferenceData;

use App\Models\Substance;
use App\Models\UsageRange;
use App\Support\ReferenceData\CasNumbers;

/**
 * E-04: the CAS numbers of the base substances to look up in PubChem: every CAS of the substances table, of the usage ranges (CPDat) and of the engine's
 * starting-point data files, plus any the operator names. A number is only taken as written in those places, never completed or guessed; one that is
 * not shaped like a CAS number, or whose check digit does not hold, is left out and returned in `skipped`.
 */
final class CollectBaseSubstanceCasAction
{
    /**
     * @param  list<string>  $extra  CAS numbers the operator adds.
     * @return array{cas: list<string>, skipped: list<string>, sources: array<string, int>}
     */
    public function __invoke(array $extra = []): array
    {
        $found = [
            'substances' => Substance::query()->whereNotNull('cas')->pluck('cas')->all(),
            'usage_ranges' => UsageRange::query()->whereNotNull('cas')->distinct()->pluck('cas')->all(),
            'engine_data_files' => $this->fromFiles(),
            'operator' => $extra,
        ];
        $cas = [];
        $skipped = [];
        $sources = [];

        foreach ($found as $source => $numbers) {
            $sources[$source] = 0;

            foreach ($numbers as $number) {
                $number = trim((string) $number);

                if (preg_match('/^\d{2,7}-\d{2}-\d$/', $number) !== 1 || ! CasNumbers::checksumHolds($number)) {
                    $skipped[] = $number;

                    continue;
                }

                $sources[$source] += isset($cas[$number]) ? 0 : 1;
                $cas[$number] = true;
            }
        }

        $list = array_keys($cas);
        sort($list, SORT_STRING);

        return ['cas' => $list, 'skipped' => array_values(array_unique($skipped)), 'sources' => $sources];
    }

    /** @return list<string> */
    private function fromFiles(): array
    {
        $numbers = [];

        foreach ((array) config('reference_data.pubchem.base_substance_files') as $file) {
            $path = str_starts_with($file, DIRECTORY_SEPARATOR) ? $file : base_path($file);

            if (is_file($path) && preg_match_all('/(?<![\d-])\d{2,7}-\d{2}-\d(?![\d-])/', (string) file_get_contents($path), $matches) > 0) {
                array_push($numbers, ...$matches[0]);
            }
        }

        return $numbers;
    }
}
