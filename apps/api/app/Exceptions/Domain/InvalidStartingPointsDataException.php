<?php

namespace App\Exceptions\Domain;

use App\Support\Families\EngineReasonText;

/** Thrown when the starting points data file fails the engine's validation, so nothing is loaded. */
class InvalidStartingPointsDataException extends BusinessRuleViolationException
{
    /** @param  list<array{property: string, reason: string}>  $missing */
    public static function rejectedByEngine(array $missing): self
    {
        $lines = array_map(fn (array $gap): string => "{$gap['property']}: ".EngineReasonText::of($gap['reason']), $missing);

        return new self(__('starting_points.exceptions.data_invalid', ['details' => implode('; ', $lines)]));
    }
}
