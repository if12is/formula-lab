<?php

namespace Tests\Feature\Security;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Exceptions\Domain\TenantIsolationException;
use App\Models\ComplianceRule;
use App\Models\MaterialComposition;
use App\Models\RuleSet;
use App\Models\Tenant;
use App\Models\TradeMaterial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * U-06 (A01, IDOR across tenants): the children of a shared catalogue row (the components of a shared material, the rules of a shared rule set) are read-only for a tenant
 * that is not the platform tenant, through the screens as well as through the models. Before U-06 a second tenant could delete a shared material's component over HTTP,
 * because the table was classified as reference data and so had no tenant rule of its own.
 */
class CrossTenantWriteTest extends TestCase
{
    use RefreshDatabase;

    protected bool $signedInAsOwner = false;

    private Tenant $platform;

    private Tenant $beta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->platform = app(EnsureDefaultTenantAction::class)();
        $this->beta = Tenant::factory()->create();
    }

    private function signInAs(Tenant $tenant): User
    {
        $user = User::factory()->owner()->inTenant($tenant)->create();
        $this->actingAs($user);

        return $user;
    }

    public function test_a_second_tenant_cannot_delete_change_or_extend_the_components_of_a_shared_material(): void
    {
        $shared = TradeMaterial::factory()->create(['tenant_id' => null]);
        $component = MaterialComposition::factory()->create(['trade_material_id' => $shared->id, 'pct_ww' => '10']);
        $this->signInAs($this->beta);

        $this->delete(route('materials.composition.destroy', [$shared, $component]))->assertForbidden();
        $this->put(route('materials.composition.update', [$shared, $component]), [
            'cas' => $component->cas, 'inci' => $component->inci, 'pct_ww' => '99', 'source_id' => $component->source_id,
            'confidence' => $component->confidence->value, 'valid_from' => '2026-01-01',
        ])->assertForbidden();
        $this->put(route('materials.composition.flags', $shared), ['composition_complete' => true])->assertForbidden();

        $this->assertNotNull(MaterialComposition::query()->find($component->id));
        $this->assertSame('10', (string) MaterialComposition::query()->find($component->id)->pct_ww);
    }

    public function test_a_tenant_may_read_the_components_of_the_shared_material_but_not_those_of_another_tenants_material(): void
    {
        $shared = TradeMaterial::factory()->create(['tenant_id' => null]);
        $sharedComponent = MaterialComposition::factory()->create(['trade_material_id' => $shared->id]);
        $theirs = TradeMaterial::factory()->create(['tenant_id' => $this->platform->id]);
        $theirComponent = MaterialComposition::factory()->create(['trade_material_id' => $theirs->id]);

        $this->signInAs($this->beta);

        $this->assertNotNull(MaterialComposition::query()->find($sharedComponent->id));
        $this->assertNull(MaterialComposition::query()->find($theirComponent->id));
        $this->delete(route('materials.composition.destroy', [$theirs, $theirComponent]))->assertNotFound();
        $this->assertDatabaseHas('material_compositions', ['id' => $theirComponent->id]);
    }

    public function test_the_platform_tenant_and_the_owner_of_a_material_still_manage_its_components(): void
    {
        $shared = TradeMaterial::factory()->create(['tenant_id' => null]);
        $sharedComponent = MaterialComposition::factory()->create(['trade_material_id' => $shared->id]);
        $own = TradeMaterial::factory()->create(['tenant_id' => $this->beta->id]);
        $ownComponent = MaterialComposition::factory()->create(['trade_material_id' => $own->id]);

        $this->signInAs($this->platform);
        $this->delete(route('materials.composition.destroy', [$shared, $sharedComponent]))->assertRedirect();
        $this->assertDatabaseMissing('material_compositions', ['id' => $sharedComponent->id]);

        $this->signInAs($this->beta);
        $this->delete(route('materials.composition.destroy', [$own, $ownComponent]))->assertRedirect();
        $this->assertDatabaseMissing('material_compositions', ['id' => $ownComponent->id]);
    }

    public function test_a_component_cannot_be_moved_under_a_shared_material_by_a_second_tenant(): void
    {
        $own = TradeMaterial::factory()->create(['tenant_id' => $this->beta->id]);
        $shared = TradeMaterial::factory()->create(['tenant_id' => null]);
        $ownComponent = MaterialComposition::factory()->create(['trade_material_id' => $own->id]);
        $this->signInAs($this->beta);

        $this->assertThrows(
            fn () => MaterialComposition::query()->create(['trade_material_id' => $shared->id, 'cas' => '64-17-5', 'pct_ww' => '1', 'source_id' => $ownComponent->source_id, 'confidence' => $ownComponent->confidence, 'valid_from' => '2026-01-01']),
            TenantIsolationException::class,
        );
        $this->assertThrows(fn () => $ownComponent->forceFill(['trade_material_id' => $shared->id])->save(), TenantIsolationException::class);
    }

    public function test_a_second_tenant_cannot_change_the_rules_of_a_shared_rule_set(): void
    {
        $set = RuleSet::factory()->create(['tenant_id' => null]);
        $rule = ComplianceRule::factory()->create(['rule_set_id' => $set->id]);
        $this->signInAs($this->beta);

        // The screen catches the refusal and answers with its message (a redirect carrying an error), never a deletion.
        $this->delete(route('compliance.rules.destroy', [$set, $rule]))->assertRedirect()->assertSessionHas('error');
        $this->assertNotNull(ComplianceRule::query()->find($rule->id));
        $this->assertThrows(fn () => $rule->forceFill(['id' => $rule->id])->delete(), TenantIsolationException::class);
    }

    public function test_a_refused_cross_tenant_write_is_a_403_not_a_server_error_and_json_clients_get_json(): void
    {
        $shared = TradeMaterial::factory()->create(['tenant_id' => null]);
        $this->signInAs($this->beta);

        $this->putJson(route('materials.composition.flags', $shared), ['composition_complete' => true])
            ->assertForbidden()
            ->assertJsonStructure(['message']);
    }
}
