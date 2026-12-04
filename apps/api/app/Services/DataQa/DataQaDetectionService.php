<?php

namespace App\Services\DataQa;

use App\Models\TradeMaterial;
use App\Support\Engine\EngineRunner;
use Illuminate\Support\Collection;

/**
 * P-06: asks the engine's data checks (packages/engine/src/data-qa) about the given materials. Read-only: it writes nothing, so the assistant tool
 * and the scan share it. The engine decides what is a conflict; this only gathers the stored data and hands the answer back.
 */
final class DataQaDetectionService
{
    public function __construct(
        private readonly EngineRunner $engine,
        private readonly DataQaInputService $input,
    ) {}

    /**
     * @param  Collection<int, TradeMaterial>  $materials
     * @return array{findings: list<array<string, mixed>>, skipped: list<array{check: string, reason: string}>}
     */
    public function detect(Collection $materials): array
    {
        if ($materials->isEmpty()) {
            return ['findings' => [], 'skipped' => []];
        }

        $tolerance = config('data_qa.unit_slip_tolerance_pct');
        $answer = $this->engine->run('data-qa', [
            'materials' => $this->input->materials($materials),
            'options' => ['unitSlipTolerancePct' => $tolerance === null ? null : (string) $tolerance],
        ]);

        return ['findings' => $answer['findings'], 'skipped' => $answer['skipped']];
    }

    /**
     * The ingredients the checks cover (all of them, or the one given).
     *
     * @return Collection<int, TradeMaterial>
     */
    public function scope(?TradeMaterial $only = null): Collection
    {
        if ($only !== null) {
            return collect([$only]);
        }

        return TradeMaterial::query()->ingredients()->orderBy('trade_name')->orderBy('id')->get();
    }
}
