<?php

namespace App\Support\Engine;

use App\Exceptions\Domain\EngineException;

/**
 * The signed batch report of the engine (packages/engine/scripts/batch-report.ts): `build` makes the document from a request, `check`
 * re-computes a stored document from the request it came from. PHP only carries the request and reads the answer.
 */
final class BatchReportEngine
{
    public function __construct(private readonly EngineRunner $engine) {}

    /**
     * @param  array<string, mixed>  $request
     * @return array{ok: bool, report?: array<string, mixed>, missing: list<array<string, mixed>>, warnings: list<string>}
     *
     * @throws EngineException
     */
    public function build(array $request): array
    {
        /** @var array{ok: bool, report?: array<string, mixed>, missing: list<array<string, mixed>>, warnings: list<string>} */
        return $this->engine->run('batch-report', ['op' => 'build', 'request' => $request]);
    }

    /**
     * @param  array<string, mixed>  $request
     * @param  array<string, mixed>  $report
     * @return array{bodyMatches: bool, recomputedMatches: bool, storedHash: string, bodyHash: string, recomputedHash: string|null}
     *
     * @throws EngineException
     */
    public function check(array $request, array $report): array
    {
        $answer = $this->engine->run('batch-report', ['op' => 'check', 'request' => $request, 'report' => $report]);

        /** @var array{bodyMatches: bool, recomputedMatches: bool, storedHash: string, bodyHash: string, recomputedHash: string|null} */
        return $answer['check'];
    }
}
