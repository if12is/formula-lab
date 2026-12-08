<?php

namespace App\Enums\Auth;

use App\Enums\Concerns\HasOptions;

/** U-08: what proved the second factor at sign-in. */
enum TwoFactorMethod: string
{
    use HasOptions;

    case Totp = 'totp';
    case RecoveryCode = 'recovery_code';
}
