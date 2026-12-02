<?php

namespace App\Services\Packaging;

use App\Enums\Production\BatchLineKind;
use App\Enums\Production\ProductionBatchStatus;
use App\Models\ProductionBatchLine;
use App\Support\DecimalNormalizer;
use App\Support\Engine\EngineRunner;

/**
 * H-04: the reject / breakage % of a packaging component as the finished production batches show it: what the operator took from
 * stock against what the finished units account for. Only the figures are gathered here; the engine decides what counts and computes
 * the percent. A component with no usable batch is a named gap, so the manual entry on the BOM line stays what the cost uses.
 * Sanad purchases carry no rejected quantity at receipt (contract "requested from Sanad"), so purchases do not feed this.
 */
final class PackagingRejectObservedService
{
    /** Stands for "the production batches" in the engine's source field (nothing is stored under it). */
    private const SOURCE = 'production:batches';

    public function __construct(private readonly EngineRunner $engine) {}

    /**
     * One engine run for any number of components.
     *
     * @param  list<string>  $materialIds
     * @return array<string, array<string, mixed>> The engine's report per component id.
     */
    public function reports(array $materialIds): array
    {
        if ($materialIds === []) {
            return [];
        }

        $lines = ProductionBatchLine::query()
            ->where('kind', BatchLineKind::Packaging)
            ->whereIn('trade_material_id', $materialIds)
            ->whereNotNull('actual_quantity')
            ->whereHas('batch', fn ($batch) => $batch->where('status', ProductionBatchStatus::Completed))
            ->with('batch.order')
            ->orderBy('weighed_at')->orderBy('id')
            ->get()
            ->groupBy('trade_material_id');

        $items = array_map(fn (string $id): array => [
            'materialId' => $id,
            'sourceId' => self::SOURCE,
            'observations' => $lines->get($id, collect())->map(fn (ProductionBatchLine $line): array => array_filter([
                'batchId' => $line->getKey(),
                'consumed' => $this->number($line->actual_quantity),
                'planned' => $this->number($line->planned_quantity),
                'plannedUnits' => $this->number($line->batch->order->units_count),
                'actualUnits' => $this->number($line->batch->actual_units),
                'completedOn' => $line->batch->completed_at->toDateString(),
            ], fn (mixed $value): bool => $value !== null))->values()->all(),
        ], array_values(array_unique($materialIds)));

        $answer = $this->engine->run('purchase-price', ['kind' => 'reject-observed', 'items' => $items]);

        return collect($answer['reports'])->keyBy('materialId')->all();
    }

    private function number(mixed $value): ?string
    {
        return $value === null ? null : DecimalNormalizer::normalize((string) $value);
    }
}
