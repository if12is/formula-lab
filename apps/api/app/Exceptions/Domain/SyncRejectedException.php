<?php

namespace App\Exceptions\Domain;

use App\Enums\Sync\SyncRejectReason;

/** A pushed change that can never be applied as sent (V-07). Carries the machine reason the device shows; the message is translated. */
class SyncRejectedException extends BusinessRuleViolationException
{
    /**
     * @param  array<string, string>  $params
     * @param  string|null  $entryKey  the idempotency key of the entry that caused it (null = the root of the group)
     */
    public function __construct(public readonly SyncRejectReason $reason, public readonly array $params = [], public readonly ?string $entryKey = null)
    {
        parent::__construct(__('sync.reject.'.$reason->value, $params));
    }

    /** @param  array<string, string>  $params */
    public static function because(SyncRejectReason $reason, array $params = [], ?string $entryKey = null): self
    {
        return new self($reason, $params, $entryKey);
    }
}
