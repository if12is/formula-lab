<?php

namespace App\Support\UsageRanges;

use App\Exceptions\Domain\UsageRangeImportException;
use App\Support\ReferenceData\CasNumbers;
use Generator;
use ZipArchive;

/**
 * Streams the ChemExpo bulk composition download (a zip holding one large CSV) and yields only the records E-06 may use: inside the detergent and
 * cosmetic product categories, labelled "reported" by the source, in percent or weight fraction, with both ends of a range stated (or one figure),
 * not the uninformative "0 to 100 %", and a fraction from 0 to 1. Every other row is counted with its reason, never silently dropped.
 */
final class CpdatCompositionReader
{
    private const REQUIRED = [
        'Data Document ID', 'Data Source', 'PUC General Category', 'PUC Product Family', 'PUC Product Type', 'DTXSID', 'Raw Chemical Name', 'Curated Chemical Name',
        'Curated CAS', 'Unit Type', 'Lower Weight Fraction', 'Upper Weight Fraction', 'Central Weight Fraction', 'Weight Fraction Type',
    ];

    /**
     * @return Generator<int, CpdatRecord>
     *
     * @throws UsageRangeImportException
     */
    public function read(string $zipPath, CpdatReadCounts $counts): Generator
    {
        $csvName = (string) config('usage_ranges.source.csv_name');
        $zip = new ZipArchive;

        if ($zip->open($zipPath) !== true) {
            throw UsageRangeImportException::notAnArchive(basename($zipPath));
        }

        $present = $zip->locateName($csvName) !== false;
        $zip->close();

        if (! $present) {
            throw UsageRangeImportException::missingPart(basename($zipPath), $csvName);
        }

        $handle = fopen('zip://'.$zipPath.'#'.$csvName, 'rb');

        if ($handle === false) {
            throw UsageRangeImportException::missingPart(basename($zipPath), $csvName);
        }

        try {
            $header = fgetcsv($handle, 0, ',', '"', '');

            if ($header === false || $header === [null]) {
                throw UsageRangeImportException::noRecords($csvName);
            }

            $header[0] = ltrim((string) $header[0], "\xEF\xBB\xBF");
            $column = array_flip(array_map('strval', $header));

            foreach (self::REQUIRED as $name) {
                if (! isset($column[$name])) {
                    throw UsageRangeImportException::missingColumn($csvName, $name);
                }
            }

            $scope = $this->scope();
            $units = array_map('strtolower', (array) config('usage_ranges.records.unit_types'));
            $kind = strtolower((string) config('usage_ranges.records.weight_fraction_type'));

            while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                if ($row === [null]) {
                    continue;
                }

                $counts->read++;
                $general = (string) ($row[$column['PUC General Category']] ?? '');
                $family = (string) ($row[$column['PUC Product Family']] ?? '');

                if (! $this->inScope($scope, $general, $family)) {
                    continue;
                }

                $counts->inScope++;
                $record = $this->record($row, $column, $general, $family, $units, $kind, $counts);

                if ($record !== null) {
                    $counts->used++;

                    yield $record;
                }
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  list<string|null>  $row
     * @param  array<string, int>  $column
     * @param  list<string>  $units
     */
    private function record(array $row, array $column, string $general, string $family, array $units, string $kind, CpdatReadCounts $counts): ?CpdatRecord
    {
        $get = fn (string $name): string => trim((string) ($row[$column[$name]] ?? ''));

        if (strtolower($get('Weight Fraction Type')) !== $kind) {
            $counts->exclude('not_reported');

            return null;
        }

        $lowerText = $get('Lower Weight Fraction');
        $upperText = $get('Upper Weight Fraction');
        $centralText = $get('Central Weight Fraction');

        if ($lowerText === '' && $upperText === '' && $centralText === '') {
            $counts->exclude('no_amount');

            return null;
        }

        if (! in_array(strtolower($get('Unit Type')), $units, true)) {
            $counts->exclude('other_unit');

            return null;
        }

        $dtxsid = $get('DTXSID');
        $cas = CasNumbers::read($get('Curated CAS'))['numbers'][0] ?? null;

        if ($dtxsid === '' && $cas === null) {
            $counts->exclude('no_substance');

            return null;
        }

        $lower = $lowerText === '' ? null : FractionScale::parse($lowerText);
        $upper = $upperText === '' ? null : FractionScale::parse($upperText);
        $central = $centralText === '' ? null : FractionScale::parse($centralText);

        if (($lowerText !== '' && $lower === null) || ($upperText !== '' && $upper === null) || ($centralText !== '' && $central === null)) {
            $counts->exclude('amount_not_a_fraction');

            return null;
        }

        if ($central !== null) {
            $low = $lower ?? $central;
            $high = $upper ?? $central;
            $point = $central;
        } elseif ($lower !== null && $upper !== null) {
            $low = $lower;
            $high = $upper;
            $point = intdiv($lower + $upper, 2);
        } else {
            $counts->exclude('one_sided');

            return null;
        }

        if ($low > $high) {
            $counts->exclude('range_reversed');

            return null;
        }

        if ($low === 0 && $high === 10 ** 17) {
            $counts->exclude('whole_range');

            return null;
        }

        $name = $get('Curated Chemical Name') !== '' ? $get('Curated Chemical Name') : $get('Raw Chemical Name');

        return new CpdatRecord(
            $dtxsid !== '' ? $dtxsid : 'CAS:'.$cas, $dtxsid !== '' ? $dtxsid : null, $cas, $name, $general, $family, $get('PUC Product Type'),
            $get('Data Document ID'), $get('Data Source'), $low, $high, $point,
        );
    }

    /** @return list<array{general: string, family: string|null}> */
    private function scope(): array
    {
        return array_values((array) config('usage_ranges.scope'));
    }

    /** @param  list<array{general: string, family: string|null}>  $scope */
    private function inScope(array $scope, string $general, string $family): bool
    {
        foreach ($scope as $entry) {
            if ($entry['general'] === $general && ($entry['family'] === null || $entry['family'] === $family)) {
                return true;
            }
        }

        return false;
    }
}
