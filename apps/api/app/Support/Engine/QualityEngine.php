<?php

namespace App\Support\Engine;

use App\Exceptions\Domain\EngineException;

/**
 * The data-quality shares (X-01) and the measurement comparisons (W-03) of the engine (packages/engine/scripts/data-quality.ts and
 * measurements.ts). Every percentage, difference and description in an answer is the engine's; PHP only counts records and shapes the input.
 * An answer is a Result: `{ok: true, value, warnings}` or `{ok: false, missing: [{property, reason}], warnings}`.
 */
final class QualityEngine
{
    public function __construct(private readonly EngineRunner $engine) {}

    /**
     * @param  list<array{group: string, calc: string, confidence: string|null, status: string, count: string}>  $rows
     * @return array{ok: bool, value?: array<string, mixed>, missing?: list<array<string, mixed>>, warnings: list<string>}
     *
     * @throws EngineException
     */
    public function dataQuality(array $rows): array
    {
        /** @var array{ok: bool, value?: array<string, mixed>, missing?: list<array<string, mixed>>, warnings: list<string>} */
        return $this->engine->run('data-quality', ['rows' => $rows]);
    }

    /**
     * @param  list<array{before: string|null, after: string|null}>  $items
     * @return list<array{ok: bool, value?: array<string, mixed>, missing?: list<array<string, mixed>>, warnings: list<string>}>
     *
     * @throws EngineException
     */
    public function costComparisons(array $items): array
    {
        return $this->many('cost-comparison', $items);
    }

    /**
     * @param  array{weighedLinesG: list<string|null>, actualWasteG: string|null, plannedUnits: string|null, actualUnits: string|null}  $item
     * @return array{ok: bool, value?: array<string, mixed>, missing?: list<array<string, mixed>>, warnings: list<string>}
     *
     * @throws EngineException
     */
    public function batchOutcome(array $item): array
    {
        return $this->many('batch-outcome', [$item])[0];
    }

    /**
     * @param  list<array{values: list<string>, step: string}>  $items
     * @return list<array{ok: bool, value?: array<string, mixed>, missing?: list<array<string, mixed>>, warnings: list<string>}>
     *
     * @throws EngineException
     */
    public function describe(array $items): array
    {
        return $this->many('describe', $items);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array{ok: bool, value?: array<string, mixed>, missing?: list<array<string, mixed>>, warnings: list<string>}>
     *
     * @throws EngineException
     */
    private function many(string $op, array $items): array
    {
        if ($items === []) {
            return [];
        }
        /** @var array{results: list<array{ok: bool, value?: array<string, mixed>, missing?: list<array<string, mixed>>, warnings: list<string>}>} $answer */
        $answer = $this->engine->run('measurements', ['op' => $op, 'items' => $items]);

        return $answer['results'];
    }
}
