<?php

namespace App\Exceptions\Domain;

use App\Support\Families\EngineReasonText;

/** Thrown when a draft cannot be started from a suggestion: the formula is not a % w/w one, or no role got a material. */
class StartingFormulaNotUsableException extends BusinessRuleViolationException
{
    /** @param  list<array{property: string, reason: string}>  $gaps */
    public static function fromEngine(array $gaps): self
    {
        $lines = array_map(fn (array $gap): string => EngineReasonText::of($gap['reason']), $gaps);

        return new self(__('starting_points.exceptions.not_usable', ['details' => implode(' ', array_unique($lines))]));
    }
}
