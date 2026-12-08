<?php

namespace Database\Factories;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Enums\Sync\SyncEntryStatus;
use App\Models\SyncEntry;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<SyncEntry> */
class SyncEntryFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'tenant_id' => fn (): string => (string) app(EnsureDefaultTenantAction::class)()->getKey(),
            'device_id' => 'device-'.fake()->bothify('????##'),
            'idempotency_key' => hash('sha256', fake()->unique()->uuid()),
            'batch_key' => null,
            'table_name' => 'prices',
            'record_id' => (string) Str::uuid(),
            'op' => 'upsert',
            'base_version' => null,
            'status' => SyncEntryStatus::Applied,
            'reason' => null,
            'reason_params' => null,
            'server_version' => hash('sha256', fake()->unique()->uuid()),
            'conflict_id' => null,
        ];
    }
}
