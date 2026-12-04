<?php

namespace App\Enums\Landed;

use App\Enums\Concerns\HasOptions;

/** Where the landed cost of a Sanad purchase stands (S-11): no shipment recorded for it, a shipment whose cost the engine could not complete, or a complete one. */
enum IntakeLandedState: string
{
    use HasOptions;

    case None = 'none';
    case Incomplete = 'incomplete';
    case Complete = 'complete';
    /** The engine could not answer now: nothing is shown as a figure. */
    case Unavailable = 'unavailable';
}
