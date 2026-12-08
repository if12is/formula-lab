<?php

namespace Tests\Concerns;

use App\Actions\Formula\ComputeFormulaVersionHashAction;
use App\Models\FormulaLine;
use App\Models\Source;
use App\Models\Tenant;
use App\Models\TradeMaterial;
use App\Support\Desktop\RecordVersion;
use App\Support\Sync\SyncIdempotencyKey;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Builds what a desktop sends to the sync API: a licence-authenticated request, outbox entries with the idempotency key a real outbox would compute,
 * and rows shaped like the mirror. All names and values are fictional test data.
 */
trait BuildsSyncFixtures
{
    use IssuesTestLicenses;

    protected Tenant $tenant;

    protected string $device = 'device-one';

    protected function setUpSync(string $tenantName = 'Acme'): void
    {
        // The install's own tenant is the one the signed-in owner belongs to (the Default tenant); another name is a separate customer.
        $this->tenant = Tenant::query()->firstOrCreate(['name' => $tenantName]);
        config(['license.public_key' => base64_encode($this->licenseKeys()['public'])]);
    }

    /** @return array<string, string> */
    protected function syncHeaders(?string $licence = null, ?string $device = null): array
    {
        return [
            'Authorization' => 'Licence '.base64_encode($licence ?? $this->signedLicense(tenant: $this->tenant->name)),
            'X-Device-Id' => $device ?? $this->device,
            'Accept' => 'application/json',
        ];
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array{idempotency_key: string, table: string, record_id: string, op: string, payload: array<string, mixed>|null, base_version: string|null}
     */
    protected function syncEntry(string $table, string $recordId, string $op, ?array $payload, ?string $base = null, ?string $device = null): array
    {
        return [
            'idempotency_key' => SyncIdempotencyKey::of($device ?? $this->device, $table, $recordId, $op, $base, $payload),
            'table' => $table,
            'record_id' => $recordId,
            'op' => $op,
            'payload' => $payload,
            'base_version' => $base,
        ];
    }

    /** @param  list<array<string, mixed>>  $items */
    protected function push(array $items, ?string $device = null, ?string $licence = null, ?string $tenantId = null): TestResponse
    {
        return $this->postJson('/api/sync/push', [
            'device_id' => $device ?? $this->device,
            'tenant_id' => $tenantId ?? $this->tenant->id,
            'batch_key' => hash('sha256', json_encode($items)),
            'items' => $items,
        ], $this->syncHeaders($licence, $device));
    }

    protected function pull(int $since = 0, ?string $device = null): TestResponse
    {
        return $this->getJson('/api/sync/pull?since='.$since, $this->syncHeaders(null, $device));
    }

    protected function uuid(): string
    {
        return (string) Str::uuid();
    }

    /** @return array<string, string|int|bool|null> */
    protected function formulaRow(string $id, string $code = 'F-OFF-1', ?string $tenantId = null): array
    {
        return ['id' => $id, 'tenant_id' => $tenantId ?? $this->tenant->id, 'code' => $code, 'name' => 'Offline '.$code, 'product_type' => 'product_type_a', 'tier' => null, 'created_at' => '2026-12-01 10:00:00', 'updated_at' => '2026-12-01 10:00:00'];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, string|int|bool|null>
     */
    protected function versionRow(string $id, string $formulaId, array $lines, int $number = 1, ?string $reason = null, ?string $parent = null, string $status = 'draft'): array
    {
        $models = array_map(fn (array $line): FormulaLine => new FormulaLine(['line_no' => $line['line_no'], 'trade_material_id' => $line['trade_material_id'], 'percent_ww' => $line['percent_ww'], 'is_qs' => $line['is_qs'], 'phase' => $line['phase'], 'addition_temp_c' => $line['addition_temp_c']]), $lines);

        return ['id' => $id, 'formula_id' => $formulaId, 'version' => $number, 'hash' => app(ComputeFormulaVersionHashAction::class)($models), 'status' => $status, 'reason' => $reason, 'parent_version_id' => $parent, 'created_at' => '2026-12-01 10:00:00'];
    }

    /** @return array<string, string|int|bool|null> */
    protected function lineRow(string $id, string $versionId, int $no, string $materialId, ?string $percent, bool $qs = false): array
    {
        return ['id' => $id, 'formula_version_id' => $versionId, 'line_no' => $no, 'trade_material_id' => $materialId, 'percent_ww' => $percent, 'is_qs' => $qs, 'phase' => null, 'addition_temp_c' => null];
    }

    /** @return array<string, string|int|bool|null> */
    protected function priceRow(string $id, string $materialId, string $sourceId, string $amount = '12.5', ?string $tenantId = null): array
    {
        return ['id' => $id, 'tenant_id' => $tenantId ?? $this->tenant->id, 'trade_material_id' => $materialId, 'sanad_supplier_uuid' => null, 'amount' => $amount, 'currency' => 'EGP', 'per_unit' => 'kg', 'quoted_on' => '2026-12-01', 'fx_rate' => null, 'fx_source' => null, 'source_id' => $sourceId, 'confidence' => 'L2_supplier_tds', 'created_at' => '2026-12-01 10:00:00', 'updated_at' => '2026-12-01 10:00:00'];
    }

    /** @return array{material: TradeMaterial, other: TradeMaterial, source: Source} */
    protected function syncCatalogue(): array
    {
        return [
            'material' => TradeMaterial::factory()->active()->create(['trade_name' => 'Material A']),
            'other' => TradeMaterial::factory()->active()->create(['trade_name' => 'Material B']),
            'source' => Source::factory()->create(['title' => 'Quote book', 'kind' => 'supplier_tds']),
        ];
    }

    /** The token the server computes for a row the device holds. */
    protected function versionOfRow(array $row): string
    {
        return RecordVersion::of($row);
    }
}
