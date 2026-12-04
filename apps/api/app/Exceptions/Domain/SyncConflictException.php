<?php

namespace App\Exceptions\Domain;

use App\Enums\Sync\SyncConflictReason;

/** A pushed change that cannot be applied because the server moved: it is parked for a person, never resolved by the code (V-07). */
class SyncConflictException extends BusinessRuleViolationException
{
    /**
     * @param  list<array{table: string, record_id: string}>  $related  records on the server that show the conflict (besides the pushed ones)
     * @param  string|null  $entryKey  the idempotency key of the entry that conflicts (null = the root of the group)
     */
    public function __construct(public readonly SyncConflictReason $reason, public readonly array $related = [], public readonly ?string $entryKey = null)
    {
        parent::__construct(__('sync.conflict.'.$reason->value));
    }

    /** @param  list<array{table: string, record_id: string}>  $related */
    public static function because(SyncConflictReason $reason, array $related = [], ?string $entryKey = null): self
    {
        return new self($reason, $related, $entryKey);
    }
}
