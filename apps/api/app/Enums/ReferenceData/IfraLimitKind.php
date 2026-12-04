<?php

namespace App\Enums\ReferenceData;

use App\Enums\Concerns\HasOptions;

/** What an IFRA standard says for one product category. Only `limit` carries a number. */
enum IfraLimitKind: string
{
    use HasOptions;

    /** A maximum acceptable concentration in the finished product, in %. */
    case Limit = 'limit';
    /** The standard states "No restriction" for the category. */
    case NoRestriction = 'no_restriction';
    /** The value is in the standard's note box ("See notebox"); no number is read from it. */
    case SeeNotebox = 'see_notebox';
    /** The cell says the ingredient is prohibited for the category. */
    case Prohibited = 'prohibited';
    /** A number with a qualifier (for example a marker substance); kept as text, no number is read. */
    case Qualified = 'qualified';
    /** The sheet has no value for the category. */
    case NotStated = 'not_stated';
}
