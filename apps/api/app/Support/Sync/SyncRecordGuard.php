<?php

namespace App\Support\Sync;

use App\Enums\Sync\SyncConflictReason;
use App\Enums\Sync\SyncRejectReason;
use App\Exceptions\Domain\SyncConflictException;
use App\Exceptions\Domain\SyncRejectedException;
use App\Support\Desktop\RecordVersion;

/**
 * The conflict rules of the sync contract for ONE record, in one place (plan/02-specs/desktop-offline.md): compare the version the device based
 * its change on with the version the server holds now. A mismatch is a conflict (parked for a person); a matching base on a record the server
 * does not edit in place is a rejection; nothing is ever merged here. `force` is used only when a person has decided: it skips the comparison
 * with the device's base, never the rules that protect the data.
 */
final class SyncRecordGuard
{
    public const CREATE = 'create';

    public const PRESENT = 'present';

    public function __construct(private readonly SyncStateReader $state) {}

    /**
     * @return string CREATE (write it) or PRESENT (the server already holds exactly this row: nothing to write)
     *
     * @throws SyncConflictException
     * @throws SyncRejectedException
     */
    public function forUpsert(SyncActor $actor, PushedEntry $entry, bool $force): string
    {
        $current = $this->state->row($entry->table, $entry->recordId, $actor->tenantId);

        if ($current === null) {
            if ($entry->baseVersion !== null && ! $force) {
                throw SyncConflictException::because(SyncConflictReason::ServerDeleted, [], $entry->key);
            }

            return self::CREATE;
        }

        if ($force) {
            throw SyncRejectedException::because(SyncRejectReason::ImmutableOnServer, [], $entry->key);
        }
        $currentVersion = (string) $this->state->version($current);
        if ($currentVersion === RecordVersion::of($entry->payload ?? [])) {
            return self::PRESENT;
        }
        if ($entry->baseVersion === null) {
            throw SyncConflictException::because(SyncConflictReason::AlreadyExistsDifferent, [], $entry->key);
        }
        if ($currentVersion !== $entry->baseVersion) {
            throw SyncConflictException::because(SyncConflictReason::BaseVersionMismatch, [], $entry->key);
        }

        // The device was up to date and changed an existing record: the server does not edit this kind of record in place.
        throw SyncRejectedException::because(SyncRejectReason::ImmutableOnServer, [], $entry->key);
    }

    /**
     * @return string PRESENT when the record is already gone
     *
     * @throws SyncConflictException
     * @throws SyncRejectedException
     */
    public function forDelete(SyncActor $actor, PushedEntry $entry, bool $force): string
    {
        $current = $this->state->row($entry->table, $entry->recordId, $actor->tenantId);
        if ($current === null) {
            return self::PRESENT;
        }
        if (! $force && $this->state->version($current) !== $entry->baseVersion) {
            throw SyncConflictException::because(SyncConflictReason::BaseVersionMismatch, [], $entry->key);
        }

        throw SyncRejectedException::because(SyncRejectReason::OperationNotAllowed, [], $entry->key);
    }
}
