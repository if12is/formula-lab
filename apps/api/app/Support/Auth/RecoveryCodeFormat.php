<?php

namespace App\Support\Auth;

/** How a recovery code is compared: lower case, with no spaces or dashes, so how it is typed does not matter. */
final class RecoveryCodeFormat
{
    public static function normalise(string $code): string
    {
        return strtolower(str_replace([' ', '-'], '', trim($code)));
    }
}
