<?php

namespace App\Services\Quality;

use App\Actions\Quality\TakeDataQualitySnapshotAction;
use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Exceptions\Domain\EngineException;
use App\Models\DataQualityRun;
use App\Models\Formula;
use App\Models\User;
use App\Services\Quality\Usage\BatchCostUsageSource;
use App\Services\Quality\Usage\ComplianceUsageSource;
use App\Services\Quality\Usage\CostReportUsageSource;
use App\Services\Quality\Usage\FormulaVersionUsageSource;
use App\Support\Clock\Clock;
use App\Support\DTOs\ValueUse;
use App\Support\Engine\QualityEngine;

/**
 * X-01: takes a data-quality snapshot. Each usage source reads the app's records the way its calculation reads them (the cost reports through the
 * engine's own report, the compliance inputs, what the optimizer chose, the recorded batch costs); the uses are counted and the engine says what
 * share each confidence level is; the run and every use are kept together (append-only) so any figure can be opened down to its values.
 */
final class DataQualitySnapshotService
{
    public function __construct(
        private readonly EnsureDefaultTenantAction $ensureDefaultTenant,
        private readonly CostReportUsageSource $costReports,
        private readonly ComplianceUsageSource $compliance,
        private readonly FormulaVersionUsageSource $versions,
        private readonly BatchCostUsageSource $batchCosts,
        private readonly QualityEngine $engine,
        private readonly TakeDataQualitySnapshotAction $take,
        private readonly Clock $clock,
    ) {}

    /** @throws EngineException When the engine cannot count what was collected. */
    public function take(?User $user): DataQualityRun
    {
        $tenantId = (string) ($this->ensureDefaultTenant)()->getKey();
        $formulas = Formula::query()->where('tenant_id', $tenantId)->orderBy('code')->get();
        $uses = [
            ...$this->costReports->collect($formulas),
            ...$this->compliance->collect($formulas),
            ...$this->versions->collect($formulas),
            ...$this->batchCosts->collect($formulas),
        ];

        $answer = $this->engine->dataQuality($this->counted($uses));
        if (! $answer['ok'] || ! isset($answer['value'])) {
            throw EngineException::invalidInput('data-quality');
        }

        return ($this->take)($tenantId, $this->clock->now(), $user?->getKey(), $uses, $answer['value'], $formulas->count());
    }

    /**
     * One row per (family, calculation, level, status) with how many uses it holds: only whole-number counting here, every share is the engine's.
     *
     * @param  list<ValueUse>  $uses
     * @return list<array{group: string, calc: string, confidence: string|null, status: string, count: string}>
     */
    private function counted(array $uses): array
    {
        $counts = [];
        foreach ($uses as $use) {
            $key = implode('|', [$use->family, $use->calc->value, $use->confidence?->value ?? '', $use->status->value]);
            $counts[$key] = [
                'group' => $use->family,
                'calc' => $use->calc->value,
                'confidence' => $use->confidence?->value,
                'status' => $use->status->value,
                'count' => (string) (((int) ($counts[$key]['count'] ?? 0)) + 1),
            ];
        }

        return array_values($counts);
    }
}
