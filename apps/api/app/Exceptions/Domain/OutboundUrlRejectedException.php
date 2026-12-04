<?php

namespace App\Exceptions\Domain;

/** U-06: a URL the server was about to call was refused by the outbound guard (SSRF). The message is translated and never echoes the URL's credentials. */
class OutboundUrlRejectedException extends BusinessRuleViolationException
{
    public static function invalid(string $purpose): self
    {
        return new self(__('exceptions.outbound_url_invalid', ['purpose' => $purpose]));
    }

    public static function scheme(string $purpose): self
    {
        return new self(__('exceptions.outbound_url_scheme', ['purpose' => $purpose]));
    }

    public static function credentials(string $purpose): self
    {
        return new self(__('exceptions.outbound_url_credentials', ['purpose' => $purpose]));
    }

    public static function forbiddenAddress(string $purpose, string $host): self
    {
        return new self(__('exceptions.outbound_url_forbidden_address', ['purpose' => $purpose, 'host' => $host]));
    }
}
