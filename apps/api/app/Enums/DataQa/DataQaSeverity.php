<?php

namespace App\Enums\DataQa;

use App\Enums\Concerns\HasOptions;

/** How serious a finding is: an error is a value that cannot be right, a warning a value that needs a look, information a check that could not run. */
enum DataQaSeverity: string
{
    use HasOptions;

    case Error = 'error';
    case Warning = 'warning';
    case Info = 'info';
}
