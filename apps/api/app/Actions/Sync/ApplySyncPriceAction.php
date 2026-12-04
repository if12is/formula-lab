<?php

namespace App\Actions\Sync;

use App\Enums\Confidence;
use App\Enums\Sync\SyncRejectReason;
use App\Exceptions\Domain\SyncConflictException;
use App\Exceptions\Domain\SyncRejectedException;
use App\Models\TradeMaterial;
use App\Services\Material\PriceService;
use App\Support\Currencies;
use App\Support\Sync\SyncActor;
use App\Support\Sync\SyncGroup;
use App\Support\Sync\SyncRecordGuard;
use App\Support\Sync\SyncStateReader;

/**
 * Applies a price quote a device made offline, through PriceService (the single write path of prices). A quote is never edited: only a new one
 * is accepted, with the id, tenant and recorded rate it was made with. Its source and confidence are required by the schema and checked here.
 */
final class ApplySyncPriceAction
{
    public function __construct(
        private readonly SyncRecordGuard $guard,
        private readonly SyncStateReader $state,
        private readonly PriceService $prices,
    ) {}

    /**
     * @return array<string, string|null> record ("table/id") => the version token the record has on the server now
     *
     * @throws SyncConflictException
     * @throws SyncRejectedException
     */
    public function __invoke(SyncActor $actor, SyncGroup $group, bool $force): array
    {
        $entry = $group->root;
        if ($entry->isDelete()) {
            throw SyncRejectedException::because(SyncRejectReason::OperationNotAllowed, [], $entry->key);
        }
        $row = (array) $entry->payload;
        $key = "prices/{$entry->recordId}";

        if ($row['tenant_id'] !== $actor->tenantId) {
            throw SyncRejectedException::because(SyncRejectReason::TenantMismatch, [], $entry->key);
        }
        if ($row['per_unit'] !== config('formula.price.per_unit')) {
            throw SyncRejectedException::because(SyncRejectReason::PriceUnitMismatch, [], $entry->key);
        }
        if (Confidence::tryFrom((string) $row['confidence']) === null || ! Currencies::isSupported((string) $row['currency'])) {
            throw SyncRejectedException::because(SyncRejectReason::PayloadInvalid, [], $entry->key);
        }

        if ($this->guard->forUpsert($actor, $entry, $force) === SyncRecordGuard::PRESENT) {
            return [$key => $this->state->version($this->state->row('prices', $entry->recordId, $actor->tenantId))];
        }

        $materialRow = $this->state->row('trade_materials', (string) $row['trade_material_id'], $actor->tenantId);
        if ($materialRow === null || $this->state->row('sources', (string) $row['source_id'], $actor->tenantId) === null) {
            throw SyncRejectedException::because(SyncRejectReason::UnknownReference, [], $entry->key);
        }

        $this->prices->add(
            TradeMaterial::query()->findOrFail($row['trade_material_id']),
            [
                'amount' => $row['amount'],
                'currency' => $row['currency'],
                'quoted_on' => $row['quoted_on'],
                'source_id' => $row['source_id'],
                'confidence' => $row['confidence'],
                'sanad_supplier_uuid' => $row['sanad_supplier_uuid'],
            ],
            null,
            ['id' => $entry->recordId, 'tenant_id' => $actor->tenantId, 'fx_rate' => $row['fx_rate'], 'fx_source' => $row['fx_source']],
        );

        return [$key => $this->state->version($this->state->row('prices', $entry->recordId, $actor->tenantId))];
    }
}
