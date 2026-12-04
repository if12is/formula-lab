<?php

namespace App\Actions\StartingPoints;

use App\Exceptions\Domain\EngineException;
use App\Exceptions\Domain\StartingFormulaNotUsableException;
use App\Models\StartingFormula;
use App\Support\Engine\EngineRunner;

/**
 * Asks the engine to turn a suggested % w/w formula into draft lines: each role takes the material the person chose, and a role with
 * no material is reported, never turned into a zero line. PHP only passes the suggestion and the choices and never sums or balances.
 */
final class BuildStartingDraftAction
{
    public function __construct(private EngineRunner $engine) {}

    /**
     * @param  array<string, string|null>  $mapping  Material id by role.
     * @return array{lines: list<array{role: string, materialId: string, percentWW: string}>, mappedTotal: string, unmappedRoles: list<string>}
     *
     * @throws StartingFormulaNotUsableException When the formula is not a % w/w one, a role is not the formula's, or no role got a material.
     * @throws EngineException When the engine cannot answer.
     */
    public function __invoke(StartingFormula $formula, array $mapping): array
    {
        $answer = $this->engine->run('starting-points', [
            'op' => 'draft',
            'formula' => [
                'code' => $formula->code,
                'basis' => $formula->basis->value === 'vv' ? 'v/v' : 'w/w',
                'importable' => $formula->importable,
                'lines' => $formula->lines,
            ],
            'mapping' => (object) $mapping,
        ]);

        if (($answer['ok'] ?? false) !== true) {
            throw StartingFormulaNotUsableException::fromEngine($answer['missing'] ?? []);
        }

        return $answer['value'];
    }
}
