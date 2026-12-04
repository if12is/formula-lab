<?php

namespace App\Enums\DataQa;

use App\Enums\Concerns\HasOptions;

/** The corrections the assistant may propose; each is applied through the existing service that owns that table, only after a person accepts. */
enum DataQaFixKind: string
{
    use HasOptions;

    case RemovePropertyValue = 'remove_property_value';
    case MarkCompositionIncomplete = 'mark_composition_incomplete';
    case RemovePrice = 'remove_price';
}
