<?php

namespace App\Services\DataQa;

use App\Actions\DataQa\ApplyDataQaFixAction;
use App\Actions\DataQa\RecordDataQaDecisionAction;
use App\Enums\DataQa\DataQaDecisionKind;
use App\Exceptions\Domain\DataQaException;
use App\Models\DataQaDecision;
use App\Models\DataQaFinding;
use Illuminate\Support\Facades\DB;

/**
 * P-06: the one place a person's decision on a finding is made. Accepting applies the proposed fix through the existing services (never a
 * direct write) and records who, when and why in the same transaction; rejecting records the same and changes no data. Before either, the engine
 * is asked again: a finding the data no longer shows is stale and nothing is decided on it.
 */
final class DataQaDecisionService
{
    public function __construct(
        private readonly DataQaDetectionService $detection,
        private readonly DataQaScanService $scan,
        private readonly ApplyDataQaFixAction $applyFix,
        private readonly RecordDataQaDecisionAction $recordDecision,
    ) {}

    /** @throws DataQaException When it was already decided, is stale, or its fix has nothing to change. */
    public function accept(DataQaFinding $finding, string $reason, ?int $userId): DataQaDecision
    {
        return $this->decide($finding, DataQaDecisionKind::Accept, $reason, $userId);
    }

    /** @throws DataQaException When it was already decided or is stale. */
    public function reject(DataQaFinding $finding, string $reason, ?int $userId): DataQaDecision
    {
        return $this->decide($finding, DataQaDecisionKind::Reject, $reason, $userId);
    }

    private function decide(DataQaFinding $finding, DataQaDecisionKind $kind, string $reason, ?int $userId): DataQaDecision
    {
        $earlier = DataQaDecision::query()->where('fingerprint', $finding->fingerprint)->first();
        if ($earlier !== null) {
            throw DataQaException::alreadyDecided($earlier->decision->value);
        }
        $this->assertStillDetected($finding);

        return DB::transaction(function () use ($finding, $kind, $reason, $userId): DataQaDecision {
            // Serialises two people deciding the same finding; the unique index on the fingerprint is the last line of defence.
            $locked = DataQaFinding::query()->whereKey($finding->getKey())->lockForUpdate()->firstOrFail();
            $earlier = DataQaDecision::query()->where('fingerprint', $locked->fingerprint)->first();
            if ($earlier !== null) {
                throw DataQaException::alreadyDecided($earlier->decision->value);
            }

            $applied = $kind === DataQaDecisionKind::Accept ? ($this->applyFix)($locked) : null;
            $decision = ($this->recordDecision)($locked, $kind, $reason, $userId, $applied);

            // The data may have changed: write what the checks say now, so the accepted finding shows as handled and resolved ones drop out.
            $this->scan->scan($locked->material);

            return $decision;
        });
    }

    /** @throws DataQaException When the engine no longer reports this finding for its material. */
    private function assertStillDetected(DataQaFinding $finding): void
    {
        $report = $this->detection->detect($this->detection->scope($finding->material));
        $present = collect($report['findings'])->contains(fn (array $current): bool => $current['fingerprint'] === $finding->fingerprint);
        if (! $present) {
            $this->scan->scan($finding->material);

            throw DataQaException::stale();
        }
    }
}
