<?php

namespace App\Services\Landed;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Enums\Landed\PriceBasis;
use App\Exceptions\Domain\EngineException;
use App\Models\Formula;
use App\Models\TradeMaterial;
use App\Services\Costing\CostApprovalService;
use App\Support\Engine\EngineRunner;

/**
 * F-13 follow-up: how many of the materials used in the CURRENT APPROVED formulas (each formula's newest approved version) have a complete delivered
 * cost (a shipment of theirs whose every gap is closed). PHP only lists the distinct materials and asks DeliveredCostService whether each has a
 * delivered candidate; the count and the percentage are the engine's (packages/engine/src/landed/coverage.ts). The owner's switch rule (above 80 %, config costing.delivered_switch_coverage_percent) is
 * answered by the engine (`thresholdExceeded`) and reported; the person still switches COSTING_DEFAULT_PRICE_BASIS.
 */
final class DeliveredCoverageService
{
    /** How many uncovered materials are named on the screen (the rest are counted). */
    public const LIST_LIMIT = 15;

    public function __construct(
        private readonly EnsureDefaultTenantAction $ensureDefaultTenant,
        private readonly CostApprovalService $approvals,
        private readonly DeliveredCostService $delivered,
        private readonly EngineRunner $engine,
    ) {}

    /**
     * @return array{used: string, covered: string, percent: string|null, switch_threshold_percent: string|null, switch_threshold_exceeded: bool, uncovered_count: int, uncovered: list<array{id: string, name: string, href: string}>, formulas_count: int, default_basis: string, default_basis_label: string}
     *
     * @throws EngineException When the engine cannot answer.
     */
    public function report(): array
    {
        $tenantId = (string) ($this->ensureDefaultTenant)()->getKey();
        $formulas = Formula::query()->where('tenant_id', $tenantId)->get();
        $materialIds = [];
        $formulasCount = 0;
        foreach ($formulas as $formula) {
            $version = $this->approvals->latestApprovedVersion($formula);
            if ($version === null) {
                continue;
            }
            $formulasCount++;
            foreach ($version->lines as $line) {
                $materialIds[(string) $line->trade_material_id] = true;
            }
        }
        $ids = array_map('strval', array_keys($materialIds));
        sort($ids);

        $quotes = $this->delivered->quotesFor($ids);
        $answer = $this->engine->run('delivered-coverage', ['items' => array_map(fn (string $id): array => ['materialId' => $id, 'hasDelivered' => ($quotes[$id] ?? []) !== []], $ids), 'thresholdPct' => (string) config('costing.delivered_switch_coverage_percent')]);
        if (($answer['ok'] ?? false) !== true || ! isset($answer['value'])) {
            throw EngineException::invalidInput('delivered-coverage');
        }
        /** @var array{used: string, covered: string, uncovered: list<string>, coveragePct: string|null, thresholdPct?: string, thresholdExceeded?: bool} $value */
        $value = $answer['value'];
        $names = TradeMaterial::query()->whereIn('id', array_slice($value['uncovered'], 0, self::LIST_LIMIT))->pluck('trade_name', 'id');
        $basis = PriceBasis::configured();

        return [
            'used' => $value['used'],
            'covered' => $value['covered'],
            'percent' => $value['coveragePct'],
            'uncovered_count' => count($value['uncovered']),
            'uncovered' => array_map(fn (string $id): array => ['id' => $id, 'name' => (string) ($names[$id] ?? $id), 'href' => route('materials.show', ['material' => $id, 'tab' => 'prices'], false)], array_slice($value['uncovered'], 0, self::LIST_LIMIT)),
            'switch_threshold_percent' => $value['thresholdPct'] ?? null,
            'switch_threshold_exceeded' => $value['thresholdExceeded'] ?? false,
            'formulas_count' => $formulasCount,
            'default_basis' => $basis->value,
            'default_basis_label' => $basis->label(),
        ];
    }
}
