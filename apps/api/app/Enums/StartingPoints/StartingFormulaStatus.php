<?php

namespace App\Enums\StartingPoints;

use App\Enums\Concerns\HasOptions;

/** What a starting formula is. Only a suggestion exists: nothing in this layer approves or verifies a formula. */
enum StartingFormulaStatus: string
{
    use HasOptions;

    case Suggestion = 'suggestion';

    public function label(): string
    {
        return __("starting_points.status.{$this->value}");
    }
}
