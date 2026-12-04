<?php

namespace App\Services\Quality\Usage;

use App\Enums\Confidence;
use App\Enums\Quality\DataQualityCalc;
use App\Enums\Quality\UsageValueKind;
use App\Models\Formula;
use App\Models\FormulaVersionProvenance;
use App\Models\Source;
use App\Support\DTOs\ValueUse;
use Illuminate\Support\Collection;

/**
 * The prices the optimizer used to make a formula version (X-01): the provenance of a generated version keeps, for each material of the answer,
 * the price source and level the optimizer chose (`used_values`, written with the version). A version made before that was recorded has no such
 * record and is not counted: the page says how many there are.
 */
final class FormulaVersionUsageSource implements ValueUseSource
{
    public function collect(Collection $formulas): array
    {
        $byId = $formulas->keyBy(fn (Formula $formula): string => (string) $formula->getKey());
        $rows = FormulaVersionProvenance::query()->with('formulaVersion.formula')->whereHas('formulaVersion', fn ($query) => $query->whereIn('formula_id', $byId->keys()->all()))->orderBy('created_at')->get();
        $sources = Source::query()->whereIn('id', $rows->flatMap(fn (FormulaVersionProvenance $row): array => array_column($row->used_values ?? [], 'sourceId'))->unique()->all())->pluck('title', 'id');
        $uses = [];
        foreach ($rows as $row) {
            $formula = $row->formulaVersion->formula;
            $subject = $formula->code.' · v'.$row->formulaVersion->version;
            foreach ($row->used_values ?? [] as $used) {
                $uses[] = ValueUse::used(
                    DataQualityCalc::FormulaVersion, $formula->product_type, $formula->getKey(), $subject, UsageValueKind::Price,
                    $used['materialName'] ?? $used['materialId'], 'price', $sources->get($used['sourceId']), Confidence::from($used['confidence']),
                    route('materials.show', ['material' => $used['materialId'], 'tab' => 'prices'], false),
                );
            }
        }

        return $uses;
    }

    /** How many generated versions have no record of the values the optimizer used. */
    public function unrecordedCount(Collection $formulas): int
    {
        return FormulaVersionProvenance::query()->whereNull('used_values')->whereHas('formulaVersion', fn ($query) => $query->whereIn('formula_id', $formulas->pluck('id')->all()))->count();
    }
}
