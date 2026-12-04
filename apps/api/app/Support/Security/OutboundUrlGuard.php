<?php

namespace App\Support\Security;

use App\Exceptions\Domain\OutboundUrlRejectedException;

/**
 * U-06 (OWASP A10): the check every server-side fetch of a configured URL goes through. Allows http(s) only (plain http only for the purposes
 * in security.outbound.allow_http), refuses credentials inside the URL, and refuses a host that is, or resolves to, a loopback, private,
 * link-local, reserved or metadata address, unless the purpose is in security.outbound.allow_private. It cannot stop DNS rebinding between this
 * check and the request (the HTTP client resolves again); the edge firewall of the deployment is the second line.
 */
final class OutboundUrlGuard
{
    /** @var callable(string): list<string> */
    private $resolver;

    /** @param  (callable(string): list<string>)|null  $resolver  Host name to its IP addresses; null uses DNS (and skips it in the testing environment). */
    public function __construct(?callable $resolver = null)
    {
        $this->resolver = $resolver ?? $this->dnsResolver(...);
    }

    /** @throws OutboundUrlRejectedException When the URL must not be called. */
    public function assert(string $url, string $purpose): void
    {
        $parts = parse_url($url);
        if ($parts === false || ! isset($parts['scheme'], $parts['host']) || $parts['host'] === '') {
            throw OutboundUrlRejectedException::invalid($purpose);
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw OutboundUrlRejectedException::credentials($purpose);
        }

        $scheme = strtolower($parts['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw OutboundUrlRejectedException::scheme($purpose);
        }
        $httpAllowed = in_array($purpose, (array) config('security.outbound.allow_http'), true);

        $host = strtolower(trim($parts['host'], '[]'));
        if (in_array($host, (array) config('security.outbound.always_blocked_hosts'), true)) {
            throw OutboundUrlRejectedException::forbiddenAddress($purpose, $host);
        }

        $allowPrivate = in_array($purpose, (array) config('security.outbound.allow_private'), true);
        $loopbackOk = app()->environment((array) config('security.outbound.allow_loopback_environments'));

        $addresses = $this->addresses($host);
        $loopbackOnly = $addresses !== [] && count(array_filter($addresses, fn (string $address): bool => $this->isLoopback($address))) === count($addresses);

        // Plain http only for the approved purposes, or to a loopback stub in local and testing (the scripted model provider of the e2e run, the mock Sanad).
        if ($scheme === 'http' && ! $httpAllowed && ! ($loopbackOnly && $loopbackOk)) {
            throw OutboundUrlRejectedException::scheme($purpose);
        }

        foreach ($addresses as $address) {
            if (in_array($address, (array) config('security.outbound.always_blocked_hosts'), true)) {
                throw OutboundUrlRejectedException::forbiddenAddress($purpose, $host);
            }
            if ($this->isLoopback($address)) {
                if (! $loopbackOk) {
                    throw OutboundUrlRejectedException::forbiddenAddress($purpose, $host);
                }

                continue;
            }
            if ($this->isLinkLocal($address) || (! $allowPrivate && $this->isPrivateOrReserved($address))) {
                throw OutboundUrlRejectedException::forbiddenAddress($purpose, $host);
            }
        }
    }

    /** @return list<string> */
    private function addresses(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }
        if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
            return ['127.0.0.1'];
        }

        return ($this->resolver)($host);
    }

    /** @return list<string> */
    private function dnsResolver(string $host): array
    {
        if (app()->environment('testing')) {
            return [];
        }

        $records = gethostbynamel($host);

        return $records === false ? [] : array_values($records);
    }

    private function isLoopback(string $ip): bool
    {
        return $ip === '::1' || str_starts_with($ip, '127.') || $ip === '0.0.0.0' || $ip === '::';
    }

    private function isLinkLocal(string $ip): bool
    {
        return str_starts_with($ip, '169.254.') || str_starts_with(strtolower($ip), 'fe80:');
    }

    private function isPrivateOrReserved(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }
}
