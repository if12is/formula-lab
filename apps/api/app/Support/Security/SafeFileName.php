<?php

namespace App\Support\Security;

/** U-06 (OWASP A01/A03): the display name kept for an uploaded file. Files are stored under a generated name; this name is only shown and offered on download. */
final class SafeFileName
{
    public static function from(string $clientName, int $maxLength = 255): string
    {
        $base = basename(str_replace('\\', '/', $clientName));
        $base = (string) preg_replace('/[\x00-\x1F\x7F]+/u', '', $base);
        $base = trim($base, " .\t");

        if ($base === '') {
            return 'file';
        }

        return mb_substr($base, 0, $maxLength);
    }
}
