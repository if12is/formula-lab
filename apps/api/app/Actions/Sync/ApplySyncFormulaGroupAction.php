<?php

namespace App\Actions\Sync;

use App\Enums\Sync\SyncConflictReason;
use App\Enums\Sync\SyncRejectReason;
use App\Exceptions\Domain\SyncConflictException;
use App\Exceptions\Domain\SyncRejectedException;
use App\Models\Formula;
use App\Models\Tenant;
use App\Services\Formula\FormulaService;
use App\Support\Sync\SyncActor;
use App\Support\Sync\SyncGroup;
use App\Support\Sync\SyncRecordGuard;
use App\Support\Sync\SyncStateReader;

/**
 * Applies a formula a device made offline (its identity row, then each of its versions with their lines), through FormulaService and
 * ApplySyncVersionGroupAction. A formula code another formula of the tenant already uses is a conflict, not an overwrite.
 */
final class ApplySyncFormulaGroupAction
{
    public function __construct(
        private readonly SyncRecordGuard $guard,
        private readonly SyncStateReader $state,
        private readonly FormulaService $formulas,
        private readonly ApplySyncVersionGroupAction $applyVersion,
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
        if ($row['tenant_id'] !== $actor->tenantId) {
            throw SyncRejectedException::because(SyncRejectReason::TenantMismatch, [], $root->key);
        }

        if ($this->guard->forUpsert($actor, $root, $force) === SyncRecordGuard::CREATE) {
            $taken = Formula::query()->where('tenant_id', $actor->tenantId)->where('code', $row['code'])->value('id');
            if ($taken !== null) {
                throw SyncConflictException::because(SyncConflictReason::CodeTaken, [['table' => 'formulas', 'record_id' => (string) $taken]], $root->key);
            }
            $this->formulas->createIdentity(Tenant::query()->findOrFail($actor->tenantId), [
                'id' => $root->recordId,
                'code' => $row['code'],
                'name' => $row['name'],
                'product_type' => $row['product_type'],
                'tier' => $row['tier'],
            ]);
        }

        $versions = ["formulas/{$root->recordId}" => $this->state->version($this->state->row('formulas', $root->recordId, $actor->tenantId))];
        foreach ($group->subgroups as $sub) {
            $versions = [...$versions, ...($this->applyVersion)($actor, $sub, $force)];
        }

        return $versions;
    }
}
