<?php

namespace App\Services\Quality\Usage;

use App\Enums\Confidence;
use App\Enums\Quality\DataQualityCalc;
use App\Enums\Quality\UsageValueKind;
use App\Models\Formula;
use App\Models\ProductionBatchCostSnapshot;
use App\Support\DTOs\ValueUse;
use Illuminate\Support\Collection;

/**
 * The prices a closed batch's actual cost used (X-01): the newest recorded run (Q-06) of each batch. Each line either carries the price source the
 * engine chose (with its level, or none when the source records none, e.g. a packaging cost typed on the batch) or is a named gap.
 */
final class BatchCostUsageSource implements ValueUseSource
{
    public function collect(Collection $formulas): array
    {
        $byId = $formulas->keyBy(fn (Formula $formula): string => (string) $formula->getKey());
        $ids = ProductionBatchCostSnapshot::query()
            ->selectRaw('distinct on (production_batch_id) id')
            ->whereIn('formula_id', $byId->keys()->all())
            ->orderBy('production_batch_id')->orderByDesc('computed_at')->orderByDesc('id')
            ->pluck('id');
        $uses = [];
        foreach (ProductionBatchCostSnapshot::query()->with('batch')->whereIn('id', $ids)->orderBy('computed_at')->get() as $snapshot) {
            $formula = $byId->get((string) $snapshot->formula_id);
            $subject = $snapshot->batch->batch_number;
            $url = route('production.batches.show', $snapshot->production_batch_id, false);
            $gapReasons = collect($snapshot->report['missing'] ?? [])->filter(fn (array $gap): bool => str_ends_with((string) ($gap['property'] ?? ''), '.price'))->mapWithKeys(fn (array $gap): array => [(string) ($gap['materialId'] ?? '') => (string) $gap['reason']]);
            foreach ($snapshot->report['lines'] ?? [] as $line) {
                if ($line['ok']) {
                    $uses[] = ValueUse::used(
                        DataQualityCalc::BatchActualCost, $formula->product_type, $formula->getKey(), $subject, UsageValueKind::Price, $line['label'], 'price',
                        $snapshot->context['sources'][$line['sourceId']]['title'] ?? null, $line['confidence'] === null ? null : Confidence::from($line['confidence']), $url,
                    );
                } elseif ($gapReasons->has((string) $line['id'])) {
                    $uses[] = ValueUse::gap(DataQualityCalc::BatchActualCost, $formula->product_type, $formula->getKey(), $subject, UsageValueKind::Price, $line['label'], 'price', $gapReasons->get((string) $line['id']), $url);
                }
            }
        }

        return $uses;
    }
}
