<?php

namespace Database\Seeders;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Enums\Confidence;
use App\Enums\SourceKind;
use App\Enums\Sync\SyncResolution;
use App\Models\Formula;
use App\Models\Price;
use App\Models\Source;
use App\Models\SyncConflict;
use App\Models\Tenant;
use App\Models\TradeMaterial;
use App\Services\Formula\FormulaService;
use App\Services\Sync\SyncConflictResolveService;
use App\Services\Sync\SyncPushService;
use App\Support\Sync\SyncActor;
use App\Support\Sync\SyncIdempotencyKey;
use App\Support\Sync\SyncStateReader;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Demo data for the sync conflicts screen (V-07): the screenshots and the Playwright spec use it. The conflicts are raised the way a device raises them, by pushing
 * entries through SyncPushService, so what the screen shows is what the real pipeline stores. All names are FICTIONAL (SYNC-DEMO-*).
 *
 *   SYNC-DEMO-DUP   a formula a device made offline whose code the server already uses (code_taken), open
 *   SYNC-DEMO-EDIT  a device edit of a formula the server changed meanwhile (base_version_mismatch), open
 *   a price quote   a device edit of a price the server changed meanwhile, open
 *   SYNC-DEMO-DONE  a code_taken conflict already decided (keep_server)
 *
 * With SYNC_DEMO_EXTRA=<tag> it also adds two open code_taken conflicts SYNC-X-<tag>-M and SYNC-X-<tag>-K, so a spec can decide its own rows on every run.
 * Idempotent. Run with `php artisan db:seed --class=SyncConflictDemoSeeder`.
 */
class SyncConflictDemoSeeder extends Seeder
{
    private const DEVICE = 'demo-desktop-1';

    public function run(SyncPushService $push, FormulaService $formulas, SyncStateReader $state, SyncConflictResolveService $resolve): void
    {
        $tenant = app(EnsureDefaultTenantAction::class)();
        $actor = new SyncActor($tenant->getKey(), self::DEVICE);

        if (! Formula::query()->where('tenant_id', $tenant->getKey())->where('code', 'SYNC-DEMO-DUP')->exists()) {
            $this->takenCode($push, $formulas, $actor, $tenant, 'SYNC-DEMO-DUP');
            $this->staleEdit($push, $formulas, $state, $actor, $tenant);
            $this->stalePrice($push, $state, $actor, $tenant);
            $done = $this->takenCode($push, $formulas, $actor, $tenant, 'SYNC-DEMO-DONE');
            $resolve->resolve($done, SyncResolution::KeepServer, 'The server formula is the one in use (demo data).', null, null);
        }

        $tag = getenv('SYNC_DEMO_EXTRA');
        if (is_string($tag) && $tag !== '') {
            $this->takenCode($push, $formulas, $actor, $tenant, "SYNC-X-{$tag}-M");
            $this->takenCode($push, $formulas, $actor, $tenant, "SYNC-X-{$tag}-K");
        }
    }

    /** The server has a formula with this code; the device pushes another one with the same code. */
    private function takenCode(SyncPushService $push, FormulaService $formulas, SyncActor $actor, Tenant $tenant, string $code): SyncConflict
    {
        $formulas->createIdentity($tenant, ['code' => $code, 'name' => "Server {$code}", 'product_type' => 'product_type_a', 'tier' => null]);
        $id = (string) Str::uuid();
        $row = ['id' => $id, 'tenant_id' => $tenant->getKey(), 'code' => $code, 'name' => "Device {$code}", 'product_type' => 'product_type_a', 'tier' => null, 'created_at' => '2026-12-01 10:00:00', 'updated_at' => '2026-12-01 10:00:00'];
        $push->push($actor, [$this->entry($actor, 'formulas', $id, $row, null)], null);

        return SyncConflict::query()->where('record_id', $id)->firstOrFail();
    }

    private function staleEdit(SyncPushService $push, FormulaService $formulas, SyncStateReader $state, SyncActor $actor, Tenant $tenant): void
    {
        $formula = $formulas->createIdentity($tenant, ['code' => 'SYNC-DEMO-EDIT', 'name' => 'Server name after the change', 'product_type' => 'product_type_a', 'tier' => null]);
        $row = [...$state->row('formulas', $formula->getKey(), $tenant->getKey()), 'name' => 'Name typed on the device'];
        $push->push($actor, [$this->entry($actor, 'formulas', $formula->getKey(), $row, hash('sha256', 'the version the device pulled earlier'))], null);
    }

    private function stalePrice(SyncPushService $push, SyncStateReader $state, SyncActor $actor, Tenant $tenant): void
    {
        $material = TradeMaterial::factory()->active()->create(['trade_name' => 'Sync demo material']);
        $source = Source::factory()->create(['title' => 'Sync demo quote book', 'kind' => SourceKind::SupplierTds]);
        $price = Price::factory()->create(['tenant_id' => $tenant->getKey(), 'trade_material_id' => $material->getKey(), 'source_id' => $source->getKey(), 'amount' => '20', 'currency' => 'EGP', 'confidence' => Confidence::L2SupplierTds]);
        $row = [...$state->row('prices', $price->getKey(), $tenant->getKey()), 'amount' => '18.5'];
        $push->push($actor, [$this->entry($actor, 'prices', $price->getKey(), $row, hash('sha256', 'an older quote'))], null);
    }

    /** @param  array<string, mixed>  $row */
    private function entry(SyncActor $actor, string $table, string $id, array $row, ?string $base): array
    {
        return ['idempotency_key' => SyncIdempotencyKey::of($actor->deviceId, $table, $id, 'upsert', $base, $row), 'table' => $table, 'record_id' => $id, 'op' => 'upsert', 'payload' => $row, 'base_version' => $base];
    }
}
