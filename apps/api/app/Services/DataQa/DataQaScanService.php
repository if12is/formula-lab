<?php

namespace App\Services\DataQa;

use App\Actions\DataQa\SyncDataQaFindingsAction;
use App\Models\TradeMaterial;

/** P-06: runs the engine's checks over the ingredients (or one) and writes the result for the review screen. Only the derived findings table changes: no material data does. */
final class DataQaScanService
{
    public function __construct(
        private readonly DataQaDetectionService $detection,
        private readonly SyncDataQaFindingsAction $sync,
    ) {}

    /** @return array{detected: int, new: int, resolved: int, skipped: list<array{check: string, reason: string}>} */
    public function scan(?TradeMaterial $only = null): array
    {
        $materials = $this->detection->scope($only);
        $report = $this->detection->detect($materials);

        return [...($this->sync)($report['findings'], $materials), 'skipped' => $report['skipped']];
    }
}
