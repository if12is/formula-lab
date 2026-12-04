<?php

namespace App\Actions\Sync;

use App\Enums\Sync\SyncRejectReason;
use App\Exceptions\Domain\SyncRejectedException;
use App\Support\Sync\PushedEntry;
use App\Support\Sync\SyncActor;
use App\Support\Sync\SyncIdempotencyKey;
use App\Support\Sync\SyncStateReader;

/** Checks one pushed entry on its own, before any record is touched: a table a device may push, the shape of its row, and that its key is the key of this content. */
final class ValidateSyncEntryAction
{
    public function __construct(private readonly SyncStateReader $state) {}

    /** @throws SyncRejectedException */
    public function __invoke(SyncActor $actor, PushedEntry $entry): void
    {
        $schema = $this->state->schema();
        $table = $schema->tables[$entry->table] ?? null;
        if ($table === null || ! $table['mutable']) {
            throw SyncRejectedException::because(SyncRejectReason::TableNotSyncable, [], $entry->key);
        }

        if ($entry->isDelete() ? $entry->payload !== null : $entry->payload === null) {
            throw SyncRejectedException::because(SyncRejectReason::PayloadInvalid, ['detail' => $entry->op], $entry->key);
        }
        if ($entry->payload !== null) {
            $problems = $this->state->validator()->problems($entry->table, $entry->payload);
            if ($problems !== []) {
                throw SyncRejectedException::because(SyncRejectReason::PayloadInvalid, ['detail' => $problems[0]], $entry->key);
            }
            if ($entry->payload['id'] !== $entry->recordId) {
                throw SyncRejectedException::because(SyncRejectReason::PayloadInvalid, ['detail' => 'id'], $entry->key);
            }
        }
        if ($entry->baseVersion !== null && preg_match('/^[0-9a-f]{64}$/', $entry->baseVersion) !== 1) {
            throw SyncRejectedException::because(SyncRejectReason::PayloadInvalid, ['detail' => 'base_version'], $entry->key);
        }

        $expected = SyncIdempotencyKey::of($actor->deviceId, $entry->table, $entry->recordId, $entry->op, $entry->baseVersion, $entry->payload);
        if (! hash_equals($expected, $entry->key)) {
            throw SyncRejectedException::because(SyncRejectReason::KeyMismatch, [], $entry->key);
        }
    }
}
