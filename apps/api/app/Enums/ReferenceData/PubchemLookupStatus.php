<?php

namespace App\Enums\ReferenceData;

use App\Enums\Concerns\HasOptions;

/** The outcome of looking one CAS number up in PubChem (E-04). */
enum PubchemLookupStatus: string
{
    use HasOptions;

    case Found = 'found';
    case NotFound = 'not_found';
    case Ambiguous = 'ambiguous';
    case Unverified = 'unverified';
}
