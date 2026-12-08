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

    /** A wrong or already used one-time code, or a recovery code that is not (or no longer) valid. Never says which. */
    public static function invalidTwoFactorCode(): self
    {
        return new self(__('exceptions.access_two_factor_invalid_code'), 'two_factor_invalid_code');
    }

    /** The password step was too long ago (or never happened in this browser): start the sign-in again. */
    public static function twoFactorExpired(): self
    {
        return new self(__('exceptions.access_two_factor_expired'), 'two_factor_expired');
    }

    public static function twoFactorAlreadyEnabled(): self
    {
        return new self(__('exceptions.access_two_factor_already_enabled'), 'two_factor_already_enabled');
    }

    public static function twoFactorNotStarted(): self
    {
        return new self(__('exceptions.access_two_factor_not_started'), 'two_factor_not_started');
    }

    public static function twoFactorNotEnabled(): self
    {
        return new self(__('exceptions.access_two_factor_not_enabled'), 'two_factor_not_enabled');
    }

    /** Asked for the account's own password (turning the second factor off, new recovery codes) and it was wrong. */
    public static function wrongPassword(): self
    {
        return new self(__('exceptions.access_wrong_password'), 'wrong_password');
    }

    public static function sessionNotFound(): self
    {
        return new self(__('exceptions.access_session_not_found'), 'session_not_found');
    }
}
