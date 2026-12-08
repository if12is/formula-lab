<?php

namespace App\Exceptions\Domain;

/** Thrown by sign-in and account management (U-01). Sign-in failures never say whether the e-mail address exists. */
class AccessException extends BusinessRuleViolationException
{
    public const INVALID_CREDENTIALS = 'invalid_credentials';

    public const THROTTLED = 'throttled';

    public const DISABLED = 'disabled';

    public function __construct(string $message, public readonly string $reason, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message);
    }

    /** The same answer for an unknown address and a wrong password. */
    public static function invalidCredentials(): self
    {
        return new self(__('exceptions.access_invalid_credentials'), self::INVALID_CREDENTIALS);
    }

    public static function throttled(int $seconds): self
    {
        return new self(__('exceptions.access_throttled', ['seconds' => $seconds, 'minutes' => (int) ceil($seconds / 60)]), self::THROTTLED, $seconds);
    }

    /** Only said after the password was right, so it tells a stranger nothing. */
    public static function disabled(): self
    {
        return new self(__('exceptions.access_disabled'), self::DISABLED);
    }

    public static function lastOwner(): self
    {
        return new self(__('exceptions.access_last_owner'), 'last_owner');
    }

    public static function ownerAlreadyExists(): self
    {
        return new self(__('exceptions.access_owner_exists'), 'owner_exists');
    }
}
