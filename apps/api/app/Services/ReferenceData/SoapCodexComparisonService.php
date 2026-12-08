<?php

namespace App\Services\ReferenceData;

use App\Enums\ReferenceData\SoapCodexVerdict;
use App\Models\CodexOilValue;
use App\Models\SoapOilRecord;
use App\Support\ReferenceData\SoapCodexComparator;

/**
 * E-08: the automatic comparison of the soapformulator.com records with the Codex CXS 210/211 ranges read from the standard. For every current record and
 * every property both sides can state (saponification value, iodine value and the fatty acids the config maps to a Codex code), each Codex row of the same
 * oil key is compared (SoapCodexComparator). Nothing is stored: the comparison is read from the two tables each time, so it is current as soon as either
 * side changes. A property with no Codex row is "no_codex": it is shown as not compared, never as agreeing.
 */
final class SoapCodexComparisonService
{
    public function __construct(private SoapCodexComparator $comparator) {}

    /**
     * @return array<string, array{name: string, verdict: SoapCodexVerdict, items: list<array<string, mixed>>}> By oil key: the worst verdict of the record and every property compared.
     */
    public function compareAll(): array
    {
        $codex = CodexOilValue::query()->whereNull('removed_at')->get()->groupBy('oil_key');
        $result = [];

        foreach (SoapOilRecord::query()->whereNull('removed_at')->orderBy('oil_key')->get() as $record) {
            $result[$record->oil_key] = $this->compareRecord($record, $codex->get($record->oil_key, collect()));
        }

        return $result;
    }

    /**
     * @param  iterable<CodexOilValue>  $codexRows  The current Codex rows of this record's oil key.
     * @return array{name: string, verdict: SoapCodexVerdict, items: list<array<string, mixed>>}
     */
    public function compareRecord(SoapOilRecord $record, iterable $codexRows): array
    {
        $byProperty = [];

        foreach ($codexRows as $row) {
            $byProperty[$this->propertyKey($row->property)][] = $row;
        }

        $items = [];
        $worst = SoapCodexVerdict::NoCodex;

        foreach ($this->soapValues($record) as $property => $soap) {
            foreach ($byProperty[$property] ?? [null] as $row) {
                $verdict = $row === null ? SoapCodexVerdict::NoCodex : $this->comparator->compare($soap, ['min' => $row->min_value, 'max' => $row->max_value]);
                $worst = $verdict->severity() > $worst->severity() ? $verdict : $worst;
                $items[] = [
                    'property' => $property,
                    'verdict' => $verdict,
                    'soap' => $soap,
                    'codex' => $row === null ? null : [
                        'standard' => $row->standard->value, 'min' => $row->min_value, 'max' => $row->max_value, 'unit' => $row->unit, 'page' => $row->source_page,
                        'review_status' => $row->review_status->value, 'raw_text' => $row->raw_text,
                    ],
                ];
            }
        }

        return ['name' => $record->name, 'verdict' => $worst, 'items' => $items];
    }

    /**
     * The report the reference-data screen shows above the list: how many current records stand each way against Codex, how many Codex ranges are stored
     * at all, and the properties that disagree (conflict first), up to the report limit. With no Codex range stored, nothing is compared and the report says so.
     *
     * @return array{records: int, codex_rows: int, compared_records: int, compared_values: int, by_verdict: array<string, int>, disagreements: list<array<string, mixed>>, disagreements_total: int}
     */
    public function summary(): array
    {
        $all = $this->compareAll();
        $byVerdict = array_fill_keys(SoapCodexVerdict::values(), 0);
        $compared = 0;
        $disagreements = [];

        foreach ($all as $oilKey => $comparison) {
            $byVerdict[$comparison['verdict']->value]++;

            foreach ($comparison['items'] as $item) {
                $compared += $item['codex'] !== null && $item['verdict'] !== SoapCodexVerdict::NoCodex ? 1 : 0;

                if (in_array($item['verdict'], [SoapCodexVerdict::Conflict, SoapCodexVerdict::Partial], true)) {
                    $disagreements[] = ['key' => $oilKey, 'name' => $comparison['name'], 'severity' => $item['verdict']->severity()] + $item;
                }
            }
        }

        usort($disagreements, fn (array $a, array $b): int => [$b['severity'], $a['key'], $a['property']] <=> [$a['severity'], $b['key'], $b['property']]);
        $limit = (int) config('reference_data.quality.conflict_list_limit', 100);

        return [
            'records' => count($all),
            'codex_rows' => CodexOilValue::query()->whereNull('removed_at')->count(),
            'compared_records' => count($all) - $byVerdict[SoapCodexVerdict::NoCodex->value],
            'compared_values' => $compared,
            'by_verdict' => $byVerdict,
            'disagreements' => array_map(fn (array $row): array => [
                'key' => $row['key'],
                'name' => $row['name'],
                'property' => $row['property'],
                'property_label' => str_starts_with($row['property'], 'fa:') ? __('reference_data.codex.properties.fatty_acid', ['code' => substr($row['property'], 3)]) : __("reference_data.codex.properties.{$row['property']}"),
                'verdict' => $row['verdict']->value,
                'verdict_label' => $row['verdict']->label(),
                'soap' => $row['soap'],
                'codex' => $row['codex'],
            ], array_slice($disagreements, 0, $limit)),
            'disagreements_total' => count($disagreements),
        ];
    }

    /**
     * The values of a record that can be set against Codex: only the ones the record actually states.
     *
     * @return array<string, array{min: string|null, max: string|null, typical: string|null}>
     */
    private function soapValues(SoapOilRecord $record): array
    {
        $values = [];

        foreach (['sap' => 'sap', 'iodine' => 'iodine'] as $property => $column) {
            $range = ['min' => $record->{$column.'_min'}, 'max' => $record->{$column.'_max'}, 'typical' => $record->{$column.'_typical'}];

            if (array_filter($range, fn (?string $value): bool => $value !== null) !== []) {
                $values[$property] = $range;
            }
        }

        $codes = (array) config('reference_data.soap_oils.fatty_acid_codes');

        foreach ($record->fatty_acids as $acid => $range) {
            if (isset($codes[$acid]) && array_filter($range, fn (?string $value): bool => $value !== null) !== []) {
                $values['fa:'.$codes[$acid]] = $range;
            }
        }

        return $values;
    }

    /** The Codex template writes a fatty acid as `fa:C12:0`; the comparison key is that code in capitals. */
    private function propertyKey(string $property): string
    {
        return str_starts_with($property, 'fa:') ? 'fa:'.strtoupper(substr($property, 3)) : $property;
    }
}
