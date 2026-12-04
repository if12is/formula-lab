<?php

namespace App\Services\Quality\Usage;

use App\Enums\Confidence;
use App\Enums\Quality\DataQualityCalc;
use App\Enums\Quality\UsageValueKind;
use App\Models\Formula;
use App\Services\Costing\CostApprovalService;
use App\Services\Costing\CostReportEngineService;
use App\Support\DTOs\ValueUse;
use Illuminate\Support\Collection;

/**
 * The prices a product's cost report reads (X-01): for the version its cost figures are about, the engine's own cost report says which
 * quote each line was costed with (its level) or that a line has no usable price (a gap); plus the level of the unit cost kept on the product.
 */
final class CostReportUsageSource implements ValueUseSource
{
    public function __construct(
        private readonly CostApprovalService $approvals,
        private readonly CostReportEngineService $engineReport,
    ) {}

    public function collect(Collection $formulas): array
    {
        $uses = [];
        foreach ($formulas as $formula) {
            $version = $this->approvals->reportingVersion($formula);
            if ($version === null) {
                continue;
            }
            $subject = $formula->code.' · v'.$version->version;
            $run = $this->engineReport->run($version);
            $gaps = collect($run['report']['missing'])->filter(fn (array $gap): bool => isset($gap['materialId']))->groupBy('materialId');
            foreach ($run['report']['lines'] as $line) {
                $id = (string) $line['materialId'];
                $name = $run['materials'][$id]->trade_name ?? $id;
                $url = route('materials.show', ['material' => $id, 'tab' => 'prices'], false);
                $quote = $line['quoteIndex'] === null || $line['quoteIndex'] < 0 ? null : ($run['quotes'][$id][$line['quoteIndex']] ?? null);
                $uses[] = $quote === null
                    ? ValueUse::gap(DataQualityCalc::CostReport, $formula->product_type, $formula->getKey(), $subject, UsageValueKind::Price, $name, 'price', (string) ($gaps->get($id)?->first()['reason'] ?? 'cost.price_missing'), $url)
                    : ValueUse::used(DataQualityCalc::CostReport, $formula->product_type, $formula->getKey(), $subject, UsageValueKind::Price, $name, 'price', $quote['source_title'] ?? null, Confidence::from($quote['confidence']), $url);
            }
            if ($formula->unit_cost !== null) {
                $formula->loadMissing('unitCostSource');
                $uses[] = ValueUse::used(DataQualityCalc::CostReport, $formula->product_type, $formula->getKey(), $subject, UsageValueKind::UnitCost, $formula->name, 'unit_cost', $formula->unitCostSource?->title, $formula->unit_cost_confidence, route('formulas.cost-report', $formula, false));
            }
        }

        return $uses;
    }
}
