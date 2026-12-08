<?php

namespace App\Services\Users;

/** U-08: what a correct password leads to. */
enum SignInOutcome: string
{
    case SignedIn = 'signed_in';
    case TwoFactorRequired = 'two_factor_required';
}
