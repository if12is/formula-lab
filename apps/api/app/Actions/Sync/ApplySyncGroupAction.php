<?php

namespace App\Actions\Sync;

use App\Enums\Sync\SyncRejectReason;
use App\Exceptions\Domain\SyncConflictException;
use App\Exceptions\Domain\SyncRejectedException;
use App\Support\Sync\SyncActor;
use App\Support\Sync\SyncGroup;
use Illuminate\Support\Facades\DB;

/** Hands a group to the action that applies its kind of record, in one transaction: either every entry of the group is written or none is. */
final class ApplySyncGroupAction
{
    public function __construct(
        private readonly ApplySyncFormulaGroupAction $formula,
        private readonly ApplySyncVersionGroupAction $version,
        private readonly ApplySyncPriceAction $price,
    ) {}

    /**
     * @param  bool  $force  true only when a person decided: the device's base version is not compared again
     * @return array<string, string|null> record ("table/id") => the version token the record has on the server now
     *
     * @throws SyncConflictException
     * @throws SyncRejectedException
     */
    public function __invoke(SyncActor $actor, SyncGroup $group, bool $force = false): array
    {
        return DB::transaction(fn (): array => match ($group->root->table) {
            'formulas' => ($this->formula)($actor, $group, $force),
            'formula_versions' => ($this->version)($actor, $group, $force),
            'prices' => ($this->price)($actor, $group, $force),
            default => throw SyncRejectedException::because(SyncRejectReason::TableNotSyncable, [], $group->root->key),
        });
    }
}
