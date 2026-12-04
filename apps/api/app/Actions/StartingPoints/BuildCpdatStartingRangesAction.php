<?php

namespace App\Actions\StartingPoints;

use App\Models\UsageRange;
use App\Models\UsageRangeImport;

/**
 * SP-2: turns the E-06 usage ranges (EPA CPDat) into starting-point ranges for the roles the picks file maps them to. Nothing is invented: a
 * pick whose substance is not in the usage ranges, or has fewer records than the configured minimum, is reported as skipped. The typical value is
 * the median of the reported records; a lowest of 0 and a highest of 100 % are left empty because they come from "<x" and ">y" declarations.
 */
final class BuildCpdatStartingRangesAction
{
    /**
     * @param  list<array{families: list<string>, role: string, general: string, family: string, type: string, cas: string, context: string}>  $picks
     * @return array{source: array<string, string>|null, ranges: list<array<string, mixed>>, skipped: list<array{pick: string, reason: string}>}
     */
    public function __invoke(array $picks): array
    {
        $minRecords = (int) config('starting_points.cpdat.min_records');
        $import = UsageRangeImport::query()->where('dataset', config('usage_ranges.dataset'))->latest('created_at')->first();
        $ranges = [];
        $skipped = [];

        foreach ($picks as $pick) {
            $label = $pick['type'].' / '.$pick['cas'].' / '.$pick['role'];
            $row = UsageRange::query()->whereNull('removed_at')
                ->where('level', 'type')->where('puc_general_category', $pick['general'])->where('puc_product_family', $pick['family'])
                ->where('puc_product_type', $pick['type'])->where('cas', $pick['cas'])
                ->orderByDesc('n_records')->orderBy('substance_key')->first();

            if ($row === null) {
                $skipped[] = ['pick' => $label, 'reason' => 'not_in_usage_ranges'];

                continue;
            }

            if ($row->n_records < $minRecords) {
                $skipped[] = ['pick' => $label, 'reason' => 'too_few_records'];

                continue;
            }

            $ranges[] = $this->range($pick, $row, $import);
        }

        return [
            'source' => $import === null ? null : [
                'id' => (string) config('starting_points.cpdat.source_id'),
                'title' => 'US EPA ChemExpo (CPDat) bulk composition download of '.$import->retrieved_at->toDateString().': reported amounts of substances in consumer products, min / median / max computed by etl:cpdat from "reported" records only',
                'publisher' => (string) config('usage_ranges.source.publisher'),
                'url' => (string) config('usage_ranges.source.landing_url'),
                'retrievedOn' => $import->retrieved_at->toDateString(),
                'confidence' => (string) config('usage_ranges.confidence'),
            ],
            'ranges' => $ranges,
            'skipped' => $skipped,
        ];
    }

    /**
     * @param  array{families: list<string>, role: string, general: string, family: string, type: string, cas: string, context: string}  $pick
     * @return array<string, mixed>
     */
    private function range(array $pick, UsageRange $row, ?UsageRangeImport $import): array
    {
        $min = $this->plain($row->min_percent);
        $max = $this->plain($row->max_percent);
        $median = $this->plain($row->median_percent);

        return [
            'id' => 'cpdat-'.implode('_', $pick['families']).'-'.$pick['role'].'-'.$pick['cas'],
            'scope' => ['families' => $pick['families']],
            'role' => $pick['role'],
            'materialClass' => $row->substance_name.' ('.$row->cas.')',
            'context' => $pick['context'],
            'min' => $min === '0' ? null : $min,
            'typical' => $median,
            'max' => $this->atLeast100($max) ? null : $max,
            'sourceId' => (string) config('starting_points.cpdat.source_id'),
            'confidence' => (string) config('usage_ranges.confidence'),
            'locator' => "CPDat usage range: {$row->puc_general_category} > {$row->puc_product_family} > {$row->puc_product_type}, {$row->substance_name} {$row->cas}".($import === null ? '' : ", import of {$import->retrieved_at->toDateString()}"),
            'quote' => "{$row->n_records} reported records in {$row->n_documents} documents from {$row->n_sources} data sources: lowest {$min} %, median {$median} %, highest {$max} % (w/w)",
            'note' => 'Reported by manufacturers (EPA CPDat), not a limit. The typical value is the median of the records; many records are coarse bands, so the median often sits at a band\'s midpoint. A lowest of 0 and a highest of 100 are left empty: they come from "<x" and ">y" style declarations.',
            'basis' => 'w/w',
        ];
    }

    /** Whether a plain non-negative decimal text is 100 or more (text comparison of the integer part: no float). */
    private function atLeast100(string $text): bool
    {
        $whole = explode('.', $text, 2)[0];

        return strlen($whole) > 3 || (strlen($whole) === 3 && $whole >= '100');
    }

    /** Exact decimal text without trailing zeros. */
    private function plain(mixed $value): string
    {
        $text = (string) $value;

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }
}
