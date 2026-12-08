<?php

namespace Database\Factories;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Enums\Sync\SyncConflictReason;
use App\Models\SyncConflict;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<SyncConflict> */
class SyncConflictFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $recordId = (string) Str::uuid();

        return [
            'tenant_id' => fn (): string => (string) app(EnsureDefaultTenantAction::class)()->getKey(),
            'device_id' => 'device-'.fake()->bothify('????##'),
            'table_name' => 'formulas',
            'record_id' => $recordId,
            'idempotency_key' => hash('sha256', fake()->unique()->uuid()),
            'reason' => SyncConflictReason::BaseVersionMismatch,
            'base_version' => hash('sha256', 'base'),
            'server_version' => hash('sha256', 'server'),
            'local_state' => ['entries' => []],
            'server_state' => ['rows' => []],
        ];
    }
}
