<?php

namespace App\Enums\Etl;

use App\Enums\Concerns\HasOptions;

enum EtlTrigger: string
{
    use HasOptions;

    case Schedule = 'schedule';
    case Manual = 'manual';
}
