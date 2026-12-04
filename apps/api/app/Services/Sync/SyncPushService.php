<?php

namespace App\Services\Sync;

use App\Actions\Sync\ApplySyncGroupAction;
use App\Actions\Sync\PlanSyncGroupsAction;
use App\Actions\Sync\RecordSyncConflictAction;
use App\Actions\Sync\RecordSyncEntryAction;
use App\Actions\Sync\ValidateSyncEntryAction;
use App\Enums\Sync\SyncEntryStatus;
use App\Enums\Sync\SyncRejectReason;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Exceptions\Domain\SyncConflictException;
use App\Exceptions\Domain\SyncRejectedException;
use App\Models\SyncEntry;
use App\Support\DTOs\SyncEntryResult;
use App\Support\Sync\PushedEntry;
use App\Support\Sync\SyncActor;
use App\Support\Sync\SyncGroup;
use App\Support\Sync\SyncStateReader;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use ValueError;

/**
 * V-07: the one place a pushed batch becomes records. For every entry: a key already answered is a `duplicate` (nothing is applied again); an
 * entry that is malformed or not allowed is `rejected`; the rest are grouped, and each group is applied through the services in its own
 * transaction together with the rows that record the answer. A group that meets a newer server version is parked as a `conflict` and nothing of
 * it is written. One bad group never stops the others (a partial batch is normal).
 */
final class SyncPushService
{
    public function __construct(
        private readonly ValidateSyncEntryAction $validate,
        private readonly PlanSyncGroupsAction $plan,
        private readonly ApplySyncGroupAction $apply,
        private readonly RecordSyncEntryAction $recordEntry,
        private readonly RecordSyncConflictAction $recordConflict,
        private readonly SyncStateReader $state,
    ) {}

    /**
     * @param  list<array{idempotency_key: string, table: string, record_id: string, op: string, payload: array<string, mixed>|null, base_version: string|null}>  $items
     * @return list<SyncEntryResult> in the order of the items
     */
    public function push(SyncActor $actor, array $items, ?string $batchKey): array
    {
        $entries = array_map(fn (array $item): PushedEntry => new PushedEntry($item['idempotency_key'], $item['table'], $item['record_id'], $item['op'], $item['payload'], $item['base_version']), $items);

        /** @var array<string, SyncEntryResult> $results */
        $results = [];
        $answered = SyncEntry::query()->where('tenant_id', $actor->tenantId)->whereIn('idempotency_key', array_map(fn (PushedEntry $e): string => $e->key, $entries))->get()->keyBy('idempotency_key');

        $fresh = [];
        foreach ($entries as $entry) {
            if (isset($results[$entry->key]) || isset($fresh[$entry->key])) {
                continue; // the same key twice in one batch: the first one decides, the second is answered as its duplicate below
            }
            $stored = $answered->get($entry->key);
            if ($stored !== null) {
                $results[$entry->key] = $this->duplicateOf($stored);

                continue;
            }
            $fresh[$entry->key] = $entry;
        }

        $valid = [];
        foreach ($fresh as $entry) {
            try {
                ($this->validate)($actor, $entry);
                $valid[] = $entry;
            } catch (SyncRejectedException $rejected) {
                $results[$entry->key] = $this->recordRejection($actor, $entry, $batchKey, $rejected->reason, $rejected->params);
            }
        }

        $plan = ($this->plan)($actor, $valid);
        foreach ($plan['rejected'] as $key => $rejected) {
            $results[$key] = $this->recordRejection($actor, $fresh[$key], $batchKey, $rejected->reason, $rejected->params);
        }
        foreach ($plan['groups'] as $group) {
            $results = [...$results, ...$this->processGroup($actor, $group, $batchKey)];
        }

        $ordered = [];
        $first = [];
        foreach ($entries as $entry) {
            if (isset($first[$entry->key])) {
                $ordered[] = $this->duplicateOfResult($results[$entry->key]);

                continue;
            }
            $first[$entry->key] = true;
            $ordered[] = $results[$entry->key];
        }

        return $ordered;
    }

    /** @return array<string, SyncEntryResult> keyed by idempotency key */
    private function processGroup(SyncActor $actor, SyncGroup $group, ?string $batchKey): array
    {
        try {
            return DB::transaction(function () use ($actor, $group, $batchKey): array {
                try {
                    $versions = ($this->apply)($actor, $group);

                    return $this->recordApplied($actor, $group, $batchKey, $versions);
                } catch (SyncConflictException $conflict) {
                    return $this->recordConflicted($actor, $group, $batchKey, $conflict);
                } catch (SyncRejectedException $rejected) {
                    return $this->recordRejectedGroup($actor, $group, $batchKey, $rejected->entryKey, $rejected->reason, $rejected->params);
                } catch (BusinessRuleViolationException $rule) {
                    return $this->recordRejectedGroup($actor, $group, $batchKey, null, SyncRejectReason::DomainRule, ['message' => $rule->getMessage()]);
                } catch (QueryException $database) {
                    if ($database instanceof UniqueConstraintViolationException && str_contains($database->getMessage(), 'sync_')) {
                        throw $database;
                    }

                    return $this->recordRejectedGroup($actor, $group, $batchKey, null, SyncRejectReason::PayloadInvalid, ['detail' => 'database']);
                } catch (InvalidArgumentException|ValueError $invalid) {
                    return $this->recordRejectedGroup($actor, $group, $batchKey, null, SyncRejectReason::PayloadInvalid, ['detail' => $invalid->getMessage()]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            // a concurrent push answered one of these keys first: what it wrote stands, this group wrote nothing
            $out = [];
            foreach ($group->entries() as $entry) {
                $stored = SyncEntry::query()->where('tenant_id', $actor->tenantId)->where('idempotency_key', $entry->key)->first();
                if ($stored !== null) {
                    $out[$entry->key] = $this->duplicateOf($stored);
                }
            }

            return $out;
        }
    }

    /**
     * @param  array<string, string|null>  $versions
     * @return array<string, SyncEntryResult>
     */
    private function recordApplied(SyncActor $actor, SyncGroup $group, ?string $batchKey, array $versions): array
    {
        $out = [];
        foreach ($group->entries() as $entry) {
            $version = $entry->isDelete() ? null : ($versions["{$entry->table}/{$entry->recordId}"] ?? null);
            ($this->recordEntry)($actor, $entry, $batchKey, SyncEntryStatus::Applied, serverVersion: $version);
            $out[$entry->key] = new SyncEntryResult($entry->key, 'applied', $version);
        }

        return $out;
    }

    /** @return array<string, SyncEntryResult> */
    private function recordConflicted(SyncActor $actor, SyncGroup $group, ?string $batchKey, SyncConflictException $conflict): array
    {
        $offender = $this->entryOf($group, $conflict->entryKey);
        $row = ($this->recordConflict)($actor, $group, $offender, $conflict->reason, $conflict->related);

        $out = [];
        foreach ($group->entries() as $entry) {
            $current = $this->state->state($entry->table, $entry->recordId, $actor->tenantId);
            ($this->recordEntry)($actor, $entry, $batchKey, SyncEntryStatus::Conflict, $conflict->reason->value, [], $current['version'], $row->getKey());
            $out[$entry->key] = new SyncEntryResult($entry->key, 'conflict', $current['version'], $current['row'], $conflict->reason->value, [], $row->getKey());
        }

        return $out;
    }

    /**
     * @param  array<string, string>  $params
     * @return array<string, SyncEntryResult>
     */
    private function recordRejectedGroup(SyncActor $actor, SyncGroup $group, ?string $batchKey, ?string $offenderKey, SyncRejectReason $reason, array $params): array
    {
        $offenderKey ??= $group->root->key;
        $out = [];
        foreach ($group->entries() as $entry) {
            $out[$entry->key] = $entry->key === $offenderKey
                ? $this->recordRejection($actor, $entry, $batchKey, $reason, $params)
                : $this->recordRejection($actor, $entry, $batchKey, SyncRejectReason::GroupRejected, []);
        }

        return $out;
    }

    /** @param  array<string, string>  $params */
    private function recordRejection(SyncActor $actor, PushedEntry $entry, ?string $batchKey, SyncRejectReason $reason, array $params): SyncEntryResult
    {
        ($this->recordEntry)($actor, $entry, $batchKey, SyncEntryStatus::Rejected, $reason->value, $params);

        return new SyncEntryResult($entry->key, 'rejected', reason: $reason->value, reasonParams: $params);
    }

    private function entryOf(SyncGroup $group, ?string $key): PushedEntry
    {
        foreach ($group->entries() as $entry) {
            if ($entry->key === $key) {
                return $entry;
            }
        }

        return $group->root;
    }

    private function duplicateOf(SyncEntry $stored): SyncEntryResult
    {
        $conflict = $stored->status === SyncEntryStatus::Conflict;
        $row = $conflict ? $this->state->row($stored->table_name, $stored->record_id, $stored->tenant_id) : null;

        return new SyncEntryResult(
            $stored->idempotency_key,
            'duplicate',
            $stored->server_version,
            $row,
            $stored->reason,
            (array) ($stored->reason_params ?? []),
            $stored->conflict_id,
            $stored->status->value,
        );
    }

    private function duplicateOfResult(SyncEntryResult $first): SyncEntryResult
    {
        return new SyncEntryResult($first->key, 'duplicate', $first->serverVersion, $first->serverRow, $first->reason, $first->reasonParams, $first->conflictId, $first->originalStatus ?? $first->status);
    }
}
