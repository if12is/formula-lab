<?php

namespace App\Services\Sync;

use App\Actions\Sync\ApplySyncGroupAction;
use App\Actions\Sync\PlanSyncGroupsAction;
use App\Actions\Sync\RecordSyncDecisionAction;
use App\Enums\Sync\SyncResolution;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Exceptions\Domain\SyncException;
use App\Models\SyncConflict;
use App\Models\SyncConflictDecision;
use App\Models\User;
use App\Support\Sync\PushedEntry;
use App\Support\Sync\SyncActor;
use App\Support\Sync\SyncFieldGuard;
use App\Support\Sync\SyncGroup;
use App\Support\Sync\SyncStateReader;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use ValueError;

/**
 * V-07: the one place a person decides a sync conflict. Keeping the server's version changes no data. Keeping the device's change (or a record
 * written by hand) applies the group through the same services as a push, with only the comparison with the device's base skipped: the rules that
 * protect the data (a formula code is unique, a version hash matches its lines, an approved version is never touched) still hold, and when one
 * of them refuses, nothing is decided. The decision, with its required reason, is written once and queued for the device.
 */
final class SyncConflictResolveService
{
    public function __construct(
        private readonly PlanSyncGroupsAction $plan,
        private readonly ApplySyncGroupAction $apply,
        private readonly RecordSyncDecisionAction $recordDecision,
        private readonly SyncFieldGuard $fields,
        private readonly SyncStateReader $state,
    ) {}

    /**
     * @param  array<string, mixed>|null  $mergeFields  merge only: the columns the person changed on the conflict's root record (the rest is the device's)
     *
     * @throws SyncException When it was decided already, the person may not see its values, the merge is not valid, or the server's rules refuse to apply it.
     */
    public function resolve(SyncConflict $conflict, SyncResolution $decision, string $reason, ?array $mergeFields, ?User $user): SyncConflictDecision
    {
        $reason = trim($reason);

        return DB::transaction(function () use ($conflict, $decision, $reason, $mergeFields, $user): SyncConflictDecision {
            // Serialises two people deciding the same conflict; the unique index on sync_conflict_id is the last line of defence.
            SyncConflict::query()->whereKey($conflict->getKey())->lockForUpdate()->firstOrFail();
            if (SyncConflictDecision::query()->where('sync_conflict_id', $conflict->getKey())->exists()) {
                throw SyncException::alreadyDecided();
            }
            if ($this->fields->touchesHidden($conflict->local_state['entries'], $user)) {
                throw SyncException::hiddenFields();
            }

            if ($decision !== SyncResolution::Merge && $mergeFields !== null) {
                throw SyncException::mergeInvalid(__('sync.errors.merge_only_with_merge'));
            }

            $applied = null;
            $resultVersion = null;
            $mergedRow = null;
            if ($decision !== SyncResolution::KeepServer) {
                $mergedRow = $decision === SyncResolution::Merge ? $this->mergedRow($conflict, (array) $mergeFields) : null;
                $group = $this->group($conflict, $mergedRow);
                $applied = $this->applyForced($conflict, $group);
                $resultVersion = $applied["{$group->root->table}/{$group->root->recordId}"] ?? null;
            }

            $row = ($this->recordDecision)($conflict, $decision, $reason, $mergedRow, $user?->getKey(), $applied, $resultVersion);
            Log::notice('sync.conflict_decided', ['conflict_id' => $conflict->getKey(), 'decision' => $decision->value, 'tenant_id' => $conflict->tenant_id, 'device_id' => $conflict->device_id, 'user_id' => $user?->getKey()]);

            return $row;
        });
    }

    /**
     * The root record of the conflict with the person's columns written over it.
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function mergedRow(SyncConflict $conflict, array $fields): array
    {
        $rootKey = $conflict->local_state['root'];
        $root = collect($conflict->local_state['entries'])->first(fn (array $entry): bool => $entry['key'] === $rootKey);
        $allowed = (array) config("sync.mergeable_columns.{$root['table']}", []);
        if ($root === null || $root['payload'] === null || $fields === [] || array_diff(array_keys($fields), $allowed) !== []) {
            throw SyncException::mergeInvalid(__('sync.errors.nothing_to_merge'));
        }

        return [...$root['payload'], ...$fields];
    }

    /**
     * Rebuilds the group from what the device sent; a merge replaces the root record with the one written by hand.
     *
     * @param  array<string, mixed>|null  $mergedRow
     */
    private function group(SyncConflict $conflict, ?array $mergedRow): SyncGroup
    {
        $entries = array_map(fn (array $entry): PushedEntry => PushedEntry::fromArray($entry), $conflict->local_state['entries']);
        if ($mergedRow !== null) {
            $rootKey = $conflict->local_state['root'];
            $root = collect($entries)->first(fn (PushedEntry $entry): bool => $entry->key === $rootKey);
            if ($root === null || $root->isDelete()) {
                throw SyncException::mergeInvalid(__('sync.errors.nothing_to_merge'));
            }
            $problems = $this->state->validator()->problems($root->table, $mergedRow);
            if ($problems !== [] || ($mergedRow['id'] ?? null) !== $root->recordId || ($mergedRow['tenant_id'] ?? $root->payload['tenant_id'] ?? null) !== ($root->payload['tenant_id'] ?? null)) {
                throw SyncException::mergeInvalid($problems[0] ?? 'id');
            }
            $entries = array_map(fn (PushedEntry $entry): PushedEntry => $entry->key === $rootKey ? new PushedEntry($entry->key, $entry->table, $entry->recordId, $entry->op, $mergedRow, $entry->baseVersion) : $entry, $entries);
        }

        $plan = ($this->plan)($this->actor($conflict), $entries);
        if ($plan['rejected'] !== [] || count($plan['groups']) !== 1) {
            throw SyncException::notApplicable(__('sync.errors.group_incomplete'));
        }

        return $plan['groups'][0];
    }

    /**
     * @return array<string, string|null>
     *
     * @throws SyncException
     */
    private function applyForced(SyncConflict $conflict, SyncGroup $group): array
    {
        try {
            return ($this->apply)($this->actor($conflict), $group, true);
        } catch (BusinessRuleViolationException $refusal) {
            throw SyncException::notApplicable($refusal->getMessage());
        } catch (QueryException|InvalidArgumentException|ValueError) {
            throw SyncException::notApplicable(__('sync.reject.payload_invalid', ['detail' => 'database']));
        }
    }

    private function actor(SyncConflict $conflict): SyncActor
    {
        return new SyncActor($conflict->tenant_id, $conflict->device_id);
    }
}
