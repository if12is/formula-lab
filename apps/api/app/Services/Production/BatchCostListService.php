<?php

namespace App\Services\Production;

use App\Enums\Production\CostVarianceDirection;
use App\Enums\Production\ProductionBatchStatus;
use App\Http\Filters\ListQuery;
use App\Models\ProductionBatch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Read side of the batch cost variance list (Q-06): every CLOSED batch with the newest recorded actual cost against the calculated one, filtered by
 * product, date range, direction of the variance and whether the figure has gaps; sorted and paginated, the state kept in the URL. A closed batch with
 * no record yet is listed with no figure (never a zero).
 */
final class BatchCostListService
{
    /**
     * @return array<string, mixed>
     */
    public function list(Request $request, string $formulaOptionsUrl): array
    {
        return ListQuery::for($this->listing(), $request)
            ->search(['batch_number', 'formula_code', 'formula_name'], 'production.batch_costs.search_placeholder')
            ->select('formula_id', optionsUrl: $formulaOptionsUrl, labelKey: 'production.batch_costs.filters.formula')
            ->dateRange('production_date', labelKey: 'production.batch_costs.filters.production_date')
            ->select('direction', CostVarianceDirection::class, column: 'variance_direction', labelKey: 'production.batch_costs.filters.direction')
            ->boolean('has_gaps', labelKey: 'production.batch_costs.filters.has_gaps')
            ->sortable(['batch' => 'batch_number', 'formula' => 'formula_code', 'date' => 'production_date', 'total' => 'total_cost', 'per_unit' => 'per_unit_cost', 'variance' => 'variance_amount', 'variance_pct'], default: 'date', direction: 'desc', labelPrefix: 'production.batch_costs.sorts')
            ->perPage(25, [10, 25, 50, 100])
            ->paginate(fn (ProductionBatch $batch): array => [
                'id' => $batch->getKey(),
                'batch_number' => $batch->batch_number,
                'formula_code' => $batch->getAttribute('formula_code'),
                'formula_name' => $batch->getAttribute('formula_name'),
                'version' => $batch->getAttribute('version_number'),
                'production_date' => $batch->getAttribute('production_date'),
                'recorded' => $batch->getAttribute('snapshot_id') !== null,
                'complete' => $batch->getAttribute('snapshot_id') !== null && ! $batch->getAttribute('has_gaps'),
                'total_cost' => $batch->getAttribute('total_cost'),
                'per_unit_cost' => $batch->getAttribute('per_unit_cost'),
                'calculated_unit_cost' => $batch->getAttribute('calculated_unit_cost'),
                'variance_amount' => $batch->getAttribute('variance_amount'),
                'variance_pct' => $batch->getAttribute('variance_pct'),
                'variance_direction' => $batch->getAttribute('variance_direction'),
                'verdict' => $batch->getAttribute('verdict'),
                'href' => route('production.batches.show', $batch, false),
            ]);
    }

    /** @return Builder<ProductionBatch> */
    private function listing(): Builder
    {
        $newest = '(select distinct on (production_batch_id) * from production_batch_cost_snapshots order by production_batch_id, computed_at desc, id desc) as snapshots';
        $derived = ProductionBatch::query()
            ->select('production_batches.*')
            ->selectRaw('formulas.id as formula_id, formulas.code as formula_code, formulas.name as formula_name, formula_versions.version as version_number')
            ->selectRaw('production_batches.started_at::date as production_date')
            ->selectRaw('snapshots.id as snapshot_id, snapshots.total_cost, snapshots.per_unit_cost, snapshots.calculated_unit_cost, snapshots.variance_amount, snapshots.variance_pct, snapshots.variance_direction, snapshots.verdict')
            ->selectRaw('coalesce(snapshots.has_gaps, false) as has_gaps')
            ->join('formula_versions', 'formula_versions.id', '=', 'production_batches.formula_version_id')
            ->join('formulas', 'formulas.id', '=', 'formula_versions.formula_id')
            ->leftJoin(DB::raw($newest), 'snapshots.production_batch_id', '=', 'production_batches.id')
            ->where('production_batches.status', ProductionBatchStatus::Completed->value);

        return ProductionBatch::query()->fromSub($derived, 'production_batches');
    }
}
