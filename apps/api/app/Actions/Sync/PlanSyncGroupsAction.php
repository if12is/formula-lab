<?php

namespace App\Actions\Sync;

use App\Enums\Sync\SyncRejectReason;
use App\Exceptions\Domain\SyncRejectedException;
use App\Support\Sync\PushedEntry;
use App\Support\Sync\SyncActor;
use App\Support\Sync\SyncGroup;
use Illuminate\Support\Facades\DB;

/**
 * Sorts the entries of one push into the groups that are applied or refused as one: a formula with its versions and lines, a version with its
 * lines, a price. An entry that cannot belong to any group (a line without its version in the same batch) is refused here, with the reason.
 * Pure planning: nothing is written.
 */
final class PlanSyncGroupsAction
{
    /**
     * @param  list<PushedEntry>  $entries
     * @return array{groups: list<SyncGroup>, rejected: array<string, SyncRejectedException>} rejected is keyed by idempotency key
     */
    public function __invoke(SyncActor $actor, array $entries): array
    {
        $rejected = [];
        $seen = [];
        $formulas = [];
        $versions = [];
        $lines = [];
        $groups = [];

        foreach ($entries as $entry) {
            $record = "{$entry->table}/{$entry->recordId}";
            if (isset($seen[$record])) {
                $rejected[$entry->key] = SyncRejectedException::because(SyncRejectReason::PayloadInvalid, [], $entry->key);

                continue;
            }
            $seen[$record] = true;

            match ($entry->table) {
                'formulas' => $formulas[$entry->recordId] = $entry,
                'formula_versions' => $entry->isDelete()
                    ? $rejected[$entry->key] = SyncRejectedException::because(SyncRejectReason::OperationNotAllowed, [], $entry->key)
                    : $versions[$entry->recordId] = $entry,
                'formula_lines' => $lines[] = $entry,
                default => $groups[] = new SyncGroup($entry),
            };
        }

        $linesOf = [];
        foreach ($lines as $line) {
            $versionId = $line->isDelete() ? $this->serverVersionOfLine($actor, $line->recordId) : ($line->payload['formula_version_id'] ?? null);
            if (! is_string($versionId) || ! isset($versions[$versionId])) {
                $rejected[$line->key] = SyncRejectedException::because(SyncRejectReason::IncompleteGroup, [], $line->key);

                continue;
            }
            $linesOf[$versionId][] = $line;
        }

        $subgroupsOf = [];
        $standalone = [];
        foreach ($versions as $versionId => $version) {
            $group = new SyncGroup($version, $linesOf[$versionId] ?? []);
            $formulaId = $version->payload['formula_id'] ?? null;
            if (is_string($formulaId) && isset($formulas[$formulaId])) {
                $subgroupsOf[$formulaId][] = $group;
            } else {
                $standalone[] = $group;
            }
        }

        foreach ($formulas as $formulaId => $formula) {
            $groups[] = new SyncGroup($formula, [], $subgroupsOf[$formulaId] ?? []);
        }

        return ['groups' => [...$groups, ...$standalone], 'rejected' => $rejected];
    }

    /** The version a line the server holds belongs to, or null when the line is not on the server or not this tenant's. */
    private function serverVersionOfLine(SyncActor $actor, string $lineId): ?string
    {
        $versionId = DB::table('formula_lines')->where('id', $lineId)->value('formula_version_id');
        if ($versionId === null) {
            return null;
        }
        $owned = DB::table('formula_versions')->join('formulas', 'formulas.id', '=', 'formula_versions.formula_id')
            ->where('formula_versions.id', $versionId)->where('formulas.tenant_id', $actor->tenantId)->exists();

        return $owned ? (string) $versionId : null;
    }
}
