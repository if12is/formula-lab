<?php

namespace App\Enums\ReferenceData;

use App\Enums\Concerns\HasOptions;

/** The kind of fat a soapformulator.com record is, as the publisher's own `category` names it (E-08). */
enum SoapOilCategory: string
{
    use HasOptions;

    case Oil = 'oil';
    case AnimalFat = 'animal-fat';
    case Butter = 'butter';
    case FattyAcid = 'fatty-acid';
    case Wax = 'wax';
    case Other = 'other';
}
