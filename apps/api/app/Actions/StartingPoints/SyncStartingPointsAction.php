<?php

namespace App\Actions\StartingPoints;

use App\Enums\StartingPoints\StartingBasis;
use App\Exceptions\Domain\EngineException;
use App\Exceptions\Domain\InvalidStartingPointsDataException;
use App\Models\ProductFamily;
use App\Models\Source;
use App\Models\StartingFormula;
use App\Models\StartingPoint;
use App\Support\Engine\EngineRunner;
use App\Support\Families\FamilyData;
use App\Support\StartingPoints\StartingPointsData;
use Illuminate\Support\Facades\DB;

/**
 * Loads the shipped starting points into the database. The engine validates the file first (no estimate, every number quoted, ranges
 * ordered, derived values recomputed, formulas summing to exactly 100 with the template's roles), so a guessed value cannot get in.
 * Idempotent: rows are matched by family and range key and rewritten from the file; a row the file no longer has is removed.
 */
final class SyncStartingPointsAction
{
    public function __construct(
        private EngineRunner $engine,
        private FamilyData $families,
        private StartingPointsData $data,
    ) {}

    /**
     * @return array{ranges: int, formulas: int}
     *
     * @throws InvalidStartingPointsDataException When the engine rejects the file.
     * @throws EngineException When the engine cannot answer.
     */
    public function __invoke(): array
    {
        $answer = $this->engine->run('starting-points', [
            'op' => 'validate',
            'data' => $this->data->document(),
            'registry' => $this->families->registry(),
            'templates' => $this->families->templates(),
        ]);

        if (($answer['ok'] ?? false) !== true) {
            throw InvalidStartingPointsDataException::rejectedByEngine($answer['missing'] ?? []);
        }

        $totals = $answer['value']['formulaTotals'];

        return DB::transaction(function () use ($totals): array {
            $sources = [];
            foreach ($this->data->sources() as $source) {
                $sources[$source['id']] = [
                    'model' => Source::query()->firstOrCreate(
                        ['kind' => config("starting_points.source_kinds.{$source['confidence']}"), 'title' => $source['title'], 'tenant_id' => null],
                        ['url' => $source['url'], 'retrieved_at' => $source['retrievedOn']],
                    ),
                    'retrieved_on' => $source['retrievedOn'],
                ];
            }

            /** @var array<string, ProductFamily> $families */
            $families = ProductFamily::query()->get()->keyBy('code')->all();
            $count = 0;
            $keep = [];

            foreach ($this->data->ranges() as $range) {
                foreach ($this->familyCodes($range['scope'], $families) as $code) {
                    $row = StartingPoint::query()->updateOrCreate(
                        ['product_family_id' => $families[$code]->getKey(), 'range_key' => $range['id']],
                        [
                            'role' => $range['role'],
                            'material_class' => $range['materialClass'],
                            'context' => $range['context'],
                            'basis' => StartingBasis::fromData($range['basis']),
                            'min_pct' => $range['min'],
                            'typical_pct' => $range['typical'],
                            'max_pct' => $range['max'],
                            'source_id' => $sources[$range['sourceId']]['model']->getKey(),
                            'confidence' => $range['confidence'],
                            'locator' => $range['locator'],
                            'quote' => $range['quote'],
                            'note' => $range['note'],
                            'derived' => isset($range['derivedFrom']),
                            'retrieved_on' => $sources[$range['sourceId']]['retrieved_on'],
                        ],
                    );
                    $keep[] = $row->getKey();
                    $count++;
                }
            }
            StartingPoint::query()->whereNotIn('id', $keep)->delete();

            foreach ($this->data->formulas() as $formula) {
                StartingFormula::query()->updateOrCreate(['code' => $formula['code']], [
                    'product_family_id' => $families[$formula['familyCode']]->getKey(),
                    'name_ar' => $formula['name']['ar'],
                    'name_en' => $formula['name']['en'],
                    'basis' => StartingBasis::fromData($formula['basis']),
                    'importable' => $formula['importable'],
                    'not_importable_reason' => $formula['notImportableReason'],
                    'lines' => $formula['lines'],
                    'extra_lines' => $formula['extraLines'],
                    'total_pct' => $totals[$formula['code']],
                    'source_id' => $sources[$formula['sourceId']]['model']->getKey(),
                    'confidence' => $formula['confidence'],
                    'locator' => $formula['locator'],
                    'quote' => $formula['quote'],
                    'note' => $formula['note'],
                    'status' => 'suggestion',
                    'retrieved_on' => $sources[$formula['sourceId']]['retrieved_on'],
                ]);
            }
            StartingFormula::query()->whereNotIn('code', array_column($this->data->formulas(), 'code'))->delete();

            return ['ranges' => $count, 'formulas' => count($this->data->formulas())];
        });
    }

    /**
     * @param  array{families?: list<string>, groups?: list<string>}  $scope
     * @param  array<string, ProductFamily>  $families
     * @return list<string> The family codes of the scope that exist in the registry.
     */
    private function familyCodes(array $scope, array $families): array
    {
        $named = $scope['families'] ?? [];
        $groups = $scope['groups'] ?? [];

        return array_values(array_keys(array_filter(
            $families,
            fn (ProductFamily $family, string $code): bool => in_array($code, $named, true) || in_array($family->group, $groups, true),
            ARRAY_FILTER_USE_BOTH,
        )));
    }
}
