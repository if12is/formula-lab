<?php

namespace App\Actions\Sync;

use App\Enums\FormulaStatus;
use App\Enums\Sync\SyncConflictReason;
use App\Enums\Sync\SyncRejectReason;
use App\Exceptions\Domain\SyncConflictException;
use App\Exceptions\Domain\SyncRejectedException;
use App\Models\Formula;
use App\Models\FormulaVersion;
use App\Services\Formula\FormulaVersionService;
use App\Support\Sync\PushedEntry;
use App\Support\Sync\SyncActor;
use App\Support\Sync\SyncGroup;
use App\Support\Sync\SyncRecordGuard;
use App\Support\Sync\SyncStateReader;

/**
 * Applies a new draft version a device made offline, with its lines, through FormulaVersionService (versions are only ever added; the server
 * never edits one in place). The version number is the server's (latest + 1): when it differs from the device's the history diverged, which is
 * a conflict. The hash the device computed must equal the one the server computes from the lines, or the whole group is refused.
 */
final class ApplySyncVersionGroupAction
{
    public function __construct(
        private readonly SyncRecordGuard $guard,
        private readonly SyncStateReader $state,
        private readonly FormulaVersionService $versions,
    ) {}

    /**
     * @return array<string, string|null> record ("table/id") => the version token the record has on the server now
     *
     * @throws SyncConflictException
     * @throws SyncRejectedException
     */
    public function __invoke(SyncActor $actor, SyncGroup $group, bool $force): array
    {
        $root = $group->root;
        if ($root->isDelete()) {
            throw SyncRejectedException::because(SyncRejectReason::OperationNotAllowed, [], $root->key);
        }
        $row = (array) $root->payload;

        $formula = Formula::query()->where('tenant_id', $actor->tenantId)->whereKey($row['formula_id'])->first();
        if ($formula === null) {
            throw SyncRejectedException::because(SyncRejectReason::ParentMissing, [], $root->key);
        }
        if ($row['status'] !== FormulaStatus::Draft->value) {
            throw SyncRejectedException::because(SyncRejectReason::StatusNotAllowed, [], $root->key);
        }

        $outcome = $this->guard->forUpsert($actor, $root, $force);
        $lines = $this->lines($actor, $group, $root);

        if ($outcome === SyncRecordGuard::CREATE) {
            $this->createVersion($actor, $formula, $group, $root, $row, $lines, $force);
        }

        return $this->versionsOf($actor, $root, $lines);
    }

    /**
     * The device's lines in order, validated for shape and for the materials they name.
     *
     * @return list<array<string, mixed>>
     */
    private function lines(SyncActor $actor, SyncGroup $group, PushedEntry $root): array
    {
        $lines = [];
        foreach ($group->children as $child) {
            if ($child->isDelete()) {
                continue;
            }
            $lineRow = (array) $child->payload;
            if ($lineRow['formula_version_id'] !== $root->recordId) {
                throw SyncRejectedException::because(SyncRejectReason::PayloadInvalid, [], $child->key);
            }
            if ($this->state->row('trade_materials', (string) $lineRow['trade_material_id'], $actor->tenantId) === null) {
                throw SyncRejectedException::because(SyncRejectReason::UnknownReference, [], $child->key);
            }
            $lines[] = ['entry' => $child, ...$lineRow];
        }
        usort($lines, fn (array $a, array $b): int => $a['line_no'] <=> $b['line_no']);
        foreach ($lines as $index => $line) {
            if ($line['line_no'] !== $index + 1) {
                throw SyncRejectedException::because(SyncRejectReason::PayloadInvalid, [], $line['entry']->key);
            }
            if ($line['is_qs'] !== ($line['percent_ww'] === null)) {
                throw SyncRejectedException::because(SyncRejectReason::PayloadInvalid, [], $line['entry']->key);
            }
        }

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<array<string, mixed>>  $lines
     */
    private function createVersion(SyncActor $actor, Formula $formula, SyncGroup $group, PushedEntry $root, array $row, array $lines, bool $force): void
    {
        foreach ($lines as $line) {
            if ($this->state->row('formula_lines', (string) $line['id'], $actor->tenantId) !== null) {
                throw SyncConflictException::because(SyncConflictReason::AlreadyExistsDifferent, [], $line['entry']->key);
            }
        }

        $latest = (int) $formula->versions()->reorder()->max('version');
        if (! $force && $row['version'] !== $latest + 1) {
            throw SyncConflictException::because(
                SyncConflictReason::VersionNumberTaken,
                $latest === 0 ? [] : [['table' => 'formula_versions', 'record_id' => (string) $formula->versions()->reorder()->orderByDesc('version')->value('id')]],
                $root->key,
            );
        }

        $parent = null;
        if ($row['parent_version_id'] !== null) {
            $parent = FormulaVersion::query()->where('formula_id', $formula->getKey())->whereKey($row['parent_version_id'])->first();
            if ($parent === null) {
                throw SyncRejectedException::because(SyncRejectReason::UnknownReference, [], $root->key);
            }
        }

        $created = $this->versions->createVersion(
            $formula,
            array_map(fn (array $line): array => [
                'id' => $line['id'],
                'trade_material_id' => $line['trade_material_id'],
                'percent_ww' => $line['percent_ww'],
                'is_qs' => $line['is_qs'],
                'phase' => $line['phase'],
                'addition_temp_c' => $line['addition_temp_c'],
            ], $lines),
            $row['reason'],
            null,
            $parent,
            $root->recordId,
        );

        if (! hash_equals($created->hash, (string) $row['hash'])) {
            throw SyncRejectedException::because(SyncRejectReason::HashMismatch, [], $root->key);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, string|null>
     */
    private function versionsOf(SyncActor $actor, PushedEntry $root, array $lines): array
    {
        $out = ["formula_versions/{$root->recordId}" => $this->state->version($this->state->row('formula_versions', $root->recordId, $actor->tenantId))];
        foreach ($lines as $line) {
            $out["formula_lines/{$line['id']}"] = $this->state->version($this->state->row('formula_lines', (string) $line['id'], $actor->tenantId));
        }

        return $out;
    }
}
