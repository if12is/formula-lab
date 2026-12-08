<?php

namespace Tests\Feature\Sync;

use App\Models\Formula;
use App\Models\FormulaVersion;
use App\Models\SyncEntry;
use App\Models\Tenant;
use App\Support\License\LicenseSigner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\Concerns\BuildsSyncFixtures;
use Tests\TestCase;

/** V-07: the sync API is authenticated by the signed licence (U-09) and nothing else; a tenant can only ever reach its own records. */
class SyncAuthTest extends TestCase
{
    use BuildsSyncFixtures, RefreshDatabase;

    /** The desktop sync endpoint authenticates by the signed licence, with no signed-in account: the test makes its requests the same way. */
    protected bool $signedInAsOwner = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSync();
    }

    private function onePrice(): array
    {
        ['material' => $m, 'source' => $s] = $this->syncCatalogue();
        $row = $this->priceRow($this->uuid(), $m->id, $s->id);

        return [$this->syncEntry('prices', $row['id'], 'upsert', $row)];
    }

    public function test_a_request_without_a_licence_is_refused_on_both_endpoints(): void
    {
        $this->postJson('/api/sync/push', ['device_id' => $this->device, 'tenant_id' => $this->tenant->id, 'items' => $this->onePrice()])->assertStatus(401);
        $this->getJson('/api/sync/pull?since=0')->assertStatus(401);
        $this->getJson('/api/sync/pull?since=0', ['Authorization' => 'Licence !!!not-base64', 'X-Device-Id' => $this->device])->assertStatus(401);
    }

    public function test_every_licence_problem_is_refused_with_its_reason(): void
    {
        $items = $this->onePrice();
        $expired = $this->signedLicense(issuedAt: '2025-01-01T00:00:00Z', expiresAt: '2025-06-01T00:00:00Z', tenant: $this->tenant->name);
        $notYet = $this->signedLicense(issuedAt: '2030-01-01T00:00:00Z', expiresAt: '2031-01-01T00:00:00Z', tenant: $this->tenant->name);
        $otherKey = $this->signedLicense(tenant: $this->tenant->name, secret: LicenseSigner::generateKeyPair()['secret']);

        $this->push($items, licence: $expired)->assertStatus(401)->assertJsonPath('message', __('sync.errors.licence_invalid', ['status' => __('license.status.expired')]));
        $this->push($items, licence: $notYet)->assertStatus(401);
        $this->push($items, licence: $otherKey)->assertStatus(401);
        $this->push($items, licence: 'not a licence')->assertStatus(401);
        $this->assertSame(0, SyncEntry::query()->count());
    }

    public function test_with_no_public_key_configured_no_licence_is_valid(): void
    {
        config(['license.public_key' => null]);

        $this->push($this->onePrice())->assertStatus(401);
    }

    public function test_a_licence_without_the_formulas_feature_is_refused(): void
    {
        $free = $this->signedLicense('free', tenant: $this->tenant->name);

        $this->push($this->onePrice(), licence: $free)->assertStatus(403)->assertJsonPath('message', __('sync.errors.feature_missing', ['feature' => 'formulas']));
    }

    public function test_a_device_bound_licence_works_only_on_its_device(): void
    {
        $bound = $this->signedLicense(tenant: $this->tenant->name, device: 'device-one');

        $this->push($this->onePrice(), licence: $bound)->assertOk();
        $this->push($this->onePrice(), device: 'device-two', licence: $bound)->assertStatus(403);
    }

    public function test_a_licence_with_the_stable_tenant_id_survives_a_tenant_rename(): void
    {
        $byId = $this->signedLicense(tenant: 'Name At Issue Time', tenantId: $this->tenant->id);
        $this->tenant->update(['name' => 'Renamed After Issue']);

        $this->push($this->onePrice(), licence: $byId)->assertOk();
        // The same tenant under its OLD name, by name only (the deprecated way), no longer matches.
        $this->push($this->onePrice(), licence: $this->signedLicense(tenant: 'Name At Issue Time'))->assertStatus(403);
    }

    public function test_a_licence_with_an_unknown_tenant_id_is_refused_even_when_the_name_matches(): void
    {
        $other = $this->signedLicense(tenant: $this->tenant->name, tenantId: '00000000-0000-4000-8000-000000000000');

        $this->push($this->onePrice(), licence: $other)->assertStatus(403)->assertJsonPath('message', __('sync.errors.unknown_tenant'));
        $this->assertSame(0, SyncEntry::query()->count());
    }

    public function test_a_name_only_licence_still_works_but_logs_the_deprecation(): void
    {
        Log::spy();

        $this->push($this->onePrice(), licence: $this->signedLicense(tenant: $this->tenant->name))->assertOk();

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'deprecated'))->once();
    }

    public function test_the_device_header_is_required_and_must_look_like_an_id(): void
    {
        $headers = $this->syncHeaders();
        unset($headers['X-Device-Id']);
        $this->getJson('/api/sync/pull?since=0', $headers)->assertStatus(400);
        $this->getJson('/api/sync/pull?since=0', [...$headers, 'X-Device-Id' => 'bad device!'])->assertStatus(400);
    }

    public function test_a_licence_for_an_unknown_or_ambiguous_tenant_is_refused(): void
    {
        $this->push($this->onePrice(), licence: $this->signedLicense(tenant: 'Nobody Ltd'))->assertStatus(403);

        Tenant::factory()->create(['name' => $this->tenant->name]);
        $this->push($this->onePrice())->assertStatus(403)->assertJsonPath('message', __('sync.errors.ambiguous_tenant'));
    }

    public function test_the_body_cannot_name_another_tenant_or_device_than_the_licence(): void
    {
        $other = Tenant::factory()->create();

        $this->push($this->onePrice(), tenantId: $other->id)->assertStatus(403);
        $this->postJson('/api/sync/push', ['device_id' => 'someone-else', 'tenant_id' => $this->tenant->id, 'items' => $this->onePrice()], $this->syncHeaders())->assertStatus(403);
        $this->assertSame(0, SyncEntry::query()->count());
    }

    public function test_tenant_isolation_a_device_cannot_touch_or_see_another_tenants_records(): void
    {
        $other = Tenant::factory()->create(['name' => 'Rival']);
        $theirs = Formula::factory()->create(['tenant_id' => $other->id, 'code' => 'F-RIVAL', 'name' => 'Rival secret']);
        ['material' => $a] = $this->syncCatalogue();

        // a version for the rival's formula: the formula is not visible to this tenant
        $versionId = $this->uuid();
        $line = $this->lineRow($this->uuid(), $versionId, 1, $a->id, '100');
        $version = $this->versionRow($versionId, $theirs->id, [$line]);
        $this->push([$this->syncEntry('formula_versions', $versionId, 'upsert', $version), $this->syncEntry('formula_lines', $line['id'], 'upsert', $line)])
            ->assertOk()->assertJsonPath('results.0.reason', 'parent_missing');
        $this->assertSame(0, FormulaVersion::query()->count());

        // a price in the rival's name
        ['source' => $s] = $this->syncCatalogue();
        $price = $this->priceRow($this->uuid(), $a->id, $s->id, '1', $other->id);
        $this->push([$this->syncEntry('prices', $price['id'], 'upsert', $price)])->assertOk()->assertJsonPath('results.0.reason', 'tenant_mismatch');

        // pulling: the rival's rows never appear
        $pull = $this->pull()->assertOk();
        $ids = array_column(array_filter($pull->json('changes'), fn (array $c): bool => $c['table'] === 'formulas'), 'record_id');
        $this->assertNotContains($theirs->id, $ids);
        $this->assertStringNotContainsString('Rival secret', $pull->getContent());

        // the same key from the other tenant is its own record: no cross-tenant duplicate
        $this->assertSame(0, SyncEntry::query()->where('tenant_id', $other->id)->count());
    }
}
