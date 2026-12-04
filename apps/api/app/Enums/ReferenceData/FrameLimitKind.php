<?php

namespace App\Enums\ReferenceData;

use App\Enums\Concerns\HasOptions;

/** How the "maximum concentration" cell of a frame formulation row reads: a plain number, the balance of the formula ("to 100"), or text that is no number. */
enum FrameLimitKind: string
{
    use HasOptions;

    case Max = 'max';
    case Balance = 'balance';
    case Unreadable = 'unreadable';
}
