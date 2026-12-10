<?php

namespace Tests\Feature\Tenancy;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Exceptions\Domain\TenantIsolationException;
use App\Models\EdaChecklistEntry;
use App\Models\Formula;
use App\Models\FormulaCostApproval;
use App\Models\FormulaLine;
use App\Models\FormulaVersion;
use App\Models\Price;
use App\Models\PriceList;
use App\Models\Source;
use App\Models\Substance;
use App\Models\Tenant;
use App\Models\TradeMaterial;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * U-04: two tenants in one database cannot see or change each other's formulas, versions, costs, price lists or materials, through the models or through the screens. Reference data
 * stays shared. The signed-in owner of TestCase is an owner of the Default tenant; the second tenant is made here.
 */
class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $signedInAsOwner = false;

    private Tenant $alpha;

    private Tenant $beta;

    private User $alphaOwner;

    private User $betaOwner;

    protected function setUp(): void
    {
        parent::setUp();

        // Alpha is the Default tenant (the install's own); beta is a second customer in the same database.
        $this->alpha = app(EnsureDefaultTenantAction::class)();
        $this->beta = Tenant::factory()->create(['name' => 'Beta Cosmetics']);
        $this->alphaOwner = User::factory()->owner()->inTenant($this->alpha)->create();
        $this->betaOwner = User::factory()->owner()->inTenant($this->beta)->create();
    }

    private function formulaFor(Tenant $tenant, string $code): Formula
    {
        return Formula::factory()->create(['tenant_id' => $tenant->id, 'code' => $code, 'name' => "Formula {$code}"]);
    }

    public function test_a_tenant_sees_only_its_own_formulas(): void
    {
        $mine = $this->formulaFor($this->alpha, 'A-1');
        $theirs = $this->formulaFor($this->beta, 'B-1');

        $this->actingAs($this->alphaOwner);
        $this->assertSame([$mine->id], Formula::query()->pluck('id')->all());
        $this->assertNull(Formula::query()->find($theirs->id));

        $this->actingAs($this->betaOwner);
        $this->assertSame([$theirs->id], Formula::query()->pluck('id')->all());
        $this->assertNull(Formula::query()->find($mine->id));
    }

    public function test_the_formula_screens_answer_404_for_another_tenants_formula(): void
    {
        $theirs = $this->formulaFor($this->beta, 'B-2');
        $mine = $this->formulaFor($this->alpha, 'A-2');
        $this->actingAs($this->alphaOwner);

        $this->get(route('formulas.show', $theirs))->assertNotFound();
        $this->get(route('formulas.compare', $theirs))->assertNotFound();
        $this->put(route('formulas.unit-cost.update', $theirs), ['unit_cost' => '10'])->assertNotFound();
        $this->put(route('formulas.claims.update', $theirs), ['claims' => []])->assertNotFound();
        $this->assertDatabaseHas('formulas', ['id' => $theirs->id, 'unit_cost' => null]);

        // Its own formula is reachable (a formula with no version yet is sent to its editor).
        $this->get(route('formulas.show', $mine))->assertRedirect(route('formulas.versions.edit', [$mine, 0]));
    }

    public function test_the_formula_list_never_contains_another_tenants_formula(): void
    {
        $this->formulaFor($this->alpha, 'A-LIST');
        $this->formulaFor($this->beta, 'B-LIST');
        $this->actingAs($this->alphaOwner);

        $this->get(route('formulas.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('list.rows', fn ($rows) => collect($rows)->pluck('code')->contains('A-LIST') && ! collect($rows)->pluck('code')->contains('B-LIST')));
    }

    public function test_a_new_formula_belongs_to_the_signed_in_tenant(): void
    {
        $this->actingAs($this->betaOwner);

        $created = Formula::query()->create(['code' => 'B-NEW', 'name' => 'New', 'product_type' => 'product_type_a']);

        $this->assertSame($this->beta->id, $created->tenant_id);
        $this->actingAs($this->alphaOwner);
        $this->assertNull(Formula::query()->where('code', 'B-NEW')->first());
    }

    public function test_versions_and_lines_follow_their_formula(): void
    {
        $theirs = $this->formulaFor($this->beta, 'B-3');
        $version = FormulaVersion::factory()->create(['formula_id' => $theirs->id]);
        $line = FormulaLine::factory()->create(['formula_version_id' => $version->id]);
        $mine = $this->formulaFor($this->alpha, 'A-3');
        $myVersion = FormulaVersion::factory()->create(['formula_id' => $mine->id]);

        $this->actingAs($this->alphaOwner);

        $this->assertSame([$myVersion->id], FormulaVersion::query()->pluck('id')->all());
        $this->assertNull(FormulaVersion::query()->find($version->id));
        $this->assertNull(FormulaLine::query()->find($line->id));
        $this->assertSame(0, FormulaLine::query()->count());
        $this->get(route('formulas.versions.edit', [$theirs, 1]))->assertNotFound();
    }

    public function test_eda_checklist_entries_follow_their_formula(): void
    {
        $mine = EdaChecklistEntry::factory()->create(['formula_id' => $this->formulaFor($this->alpha, 'A-EDA')->id]);
        $theirs = EdaChecklistEntry::factory()->create(['formula_id' => $this->formulaFor($this->beta, 'B-EDA')->id]);

        $this->actingAs($this->alphaOwner);
        $this->assertSame([$mine->id], EdaChecklistEntry::query()->pluck('id')->all());
        $this->assertNull(EdaChecklistEntry::query()->find($theirs->id));

        $this->expectException(TenantIsolationException::class);
        EdaChecklistEntry::factory()->create(['formula_id' => $theirs->formula_id, 'item_code' => 'doc_b']);
    }

    public function test_a_version_cannot_be_added_under_another_tenants_formula(): void
    {
        $theirs = $this->formulaFor($this->beta, 'B-4');
        $this->actingAs($this->alphaOwner);

        $this->assertThrows(fn () => FormulaVersion::factory()->create(['formula_id' => $theirs->id]), TenantIsolationException::class);
        $this->assertSame(0, DB::table('formula_versions')->where('formula_id', $theirs->id)->count());
    }

    public function test_costs_are_isolated_cost_approvals_and_price_lists(): void
    {
        $theirsFormula = $this->formulaFor($this->beta, 'B-5');
        $theirsList = PriceList::factory()->create(['tenant_id' => $this->beta->id, 'name' => 'Beta wholesale']);
        $mineList = PriceList::factory()->create(['tenant_id' => $this->alpha->id, 'name' => 'Alpha wholesale']);
        $approval = FormulaCostApproval::factory()->create(['tenant_id' => $this->beta->id, 'formula_id' => $theirsFormula->id]);

        $this->actingAs($this->alphaOwner);

        $this->assertSame([$mineList->id], PriceList::query()->pluck('id')->all());
        $this->assertNull(FormulaCostApproval::query()->find($approval->id));
        $this->get(route('price-lists.show', $theirsList))->assertNotFound();
        $this->get(route('price-lists.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('list.rows', fn ($rows) => ! collect($rows)->pluck('name')->contains('Beta wholesale')));
    }

    public function test_a_tenant_cannot_update_or_delete_another_tenants_row_even_with_the_model_in_hand(): void
    {
        $theirs = $this->formulaFor($this->beta, 'B-6');
        $this->actingAs($this->alphaOwner);

        $this->assertThrows(fn () => $theirs->forceFill(['name' => 'hijacked'])->save(), TenantIsolationException::class);
        $this->assertThrows(fn () => $theirs->delete(), TenantIsolationException::class);
        $this->assertSame('Formula B-6', DB::table('formulas')->where('id', $theirs->id)->value('name'));
    }

    public function test_a_row_cannot_be_moved_to_another_tenant(): void
    {
        $mine = $this->formulaFor($this->alpha, 'A-7');
        $this->actingAs($this->alphaOwner);

        $this->assertThrows(fn () => $mine->forceFill(['tenant_id' => $this->beta->id])->save(), TenantIsolationException::class);
        $this->assertSame($this->alpha->id, DB::table('formulas')->where('id', $mine->id)->value('tenant_id'));
    }

    public function test_materials_prices_and_sources_are_the_shared_catalogue_plus_each_tenants_own(): void
    {
        $shared = TradeMaterial::factory()->create(['tenant_id' => null, 'trade_name' => 'Shared catalogue material']);
        $alphaOwn = TradeMaterial::factory()->create(['tenant_id' => $this->alpha->id, 'trade_name' => 'Alpha own material']);
        $betaOwn = TradeMaterial::factory()->create(['tenant_id' => $this->beta->id, 'trade_name' => 'Beta own material']);
        $betaPrice = Price::factory()->create(['tenant_id' => $this->beta->id, 'trade_material_id' => $betaOwn->id]);
        $betaSource = Source::factory()->create(['tenant_id' => $this->beta->id]);

        $this->actingAs($this->alphaOwner);

        $names = TradeMaterial::query()->pluck('trade_name')->all();
        $this->assertContains('Shared catalogue material', $names);
        $this->assertContains('Alpha own material', $names);
        $this->assertNotContains('Beta own material', $names);
        $this->assertNull(Price::query()->find($betaPrice->id));
        $this->assertNull(Source::query()->find($betaSource->id));
        $this->get(route('materials.show', $betaOwn))->assertNotFound();
        $this->get(route('materials.show', $shared))->assertOk();
        $this->get(route('materials.show', $alphaOwn))->assertOk();
    }

    public function test_a_tenant_may_read_the_shared_catalogue_but_only_the_platform_tenant_may_change_it(): void
    {
        $shared = TradeMaterial::factory()->create(['tenant_id' => null, 'trade_name' => 'Shared catalogue material']);

        $this->actingAs($this->betaOwner);
        $this->assertNotNull(TradeMaterial::query()->find($shared->id));
        $this->assertThrows(fn () => TradeMaterial::query()->find($shared->id)->forceFill(['trade_name' => 'changed by beta'])->save(), TenantIsolationException::class);
        $this->assertSame('Shared catalogue material', DB::table('trade_materials')->where('id', $shared->id)->value('trade_name'));

        $this->actingAs($this->alphaOwner);
        TradeMaterial::query()->find($shared->id)->forceFill(['trade_name' => 'changed by the platform tenant'])->save();
        $this->assertSame('changed by the platform tenant', DB::table('trade_materials')->where('id', $shared->id)->value('trade_name'));
    }

    public function test_a_material_made_by_a_tenant_is_its_own(): void
    {
        $this->actingAs($this->betaOwner);
        $made = TradeMaterial::query()->create(['substance_id' => Substance::factory()->create()->id, 'trade_name' => 'Made by beta']);

        $this->assertSame($this->beta->id, $made->tenant_id);
        $this->actingAs($this->alphaOwner);
        $this->assertNull(TradeMaterial::query()->find($made->id));
    }

    public function test_reference_data_is_global(): void
    {
        $substance = Substance::factory()->create();

        $this->actingAs($this->alphaOwner);
        $this->assertNotNull(Substance::query()->find($substance->id));
        $this->actingAs($this->betaOwner);
        $this->assertNotNull(Substance::query()->find($substance->id));
    }

    public function test_nothing_signed_in_means_nothing_is_narrowed_the_install_itself(): void
    {
        $this->formulaFor($this->alpha, 'A-8');
        $this->formulaFor($this->beta, 'B-8');

        $this->assertSame(2, Formula::query()->count());
        $this->assertNull(app(CurrentTenant::class)->id());
    }

    public function test_run_as_narrows_a_task_to_one_tenant_and_restores_afterwards(): void
    {
        $this->formulaFor($this->alpha, 'A-9');
        $this->formulaFor($this->beta, 'B-9');

        $seen = app(CurrentTenant::class)->runAs($this->beta->id, fn () => Formula::query()->pluck('code')->all());

        $this->assertSame(['B-9'], $seen);
        $this->assertSame(2, Formula::query()->count());
    }

    public function test_the_signed_in_account_decides_the_tenant_never_the_request(): void
    {
        $this->formulaFor($this->beta, 'B-10');
        $this->actingAs($this->alphaOwner);

        $this->get(route('formulas.index', ['tenant_id' => $this->beta->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('list.rows', fn ($rows) => ! collect($rows)->pluck('code')->contains('B-10')));
        $this->assertSame($this->alpha->id, app(EnsureDefaultTenantAction::class)()->id);
    }

    // ---- accounts -------------------------------------------------------------------------------------------------------------------

    public function test_the_users_screen_lists_only_the_tenants_own_accounts_and_cannot_reach_another(): void
    {
        $this->actingAs($this->alphaOwner);

        $this->get(route('users.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('list.rows', fn ($rows) => collect($rows)->pluck('id')->contains($this->alphaOwner->id) && ! collect($rows)->pluck('id')->contains($this->betaOwner->id)));
        $this->put(route('users.role.update', $this->betaOwner), ['role' => 'chemist'])->assertNotFound();
        $this->post(route('users.disable', $this->betaOwner), [])->assertNotFound();
        $this->assertSame('owner', $this->betaOwner->fresh()->role);
        $this->assertNull($this->betaOwner->fresh()->disabled_at);
    }

    public function test_an_account_created_by_an_owner_joins_that_owners_tenant(): void
    {
        $this->actingAs($this->betaOwner);

        $this->post(route('users.store'), ['name' => 'Beta Chemist', 'email' => 'chem@beta.test', 'password' => 'a long enough password', 'password_confirmation' => 'a long enough password', 'role' => 'chemist'])->assertSessionHasNoErrors();

        $this->assertSame($this->beta->id, User::query()->where('email', 'chem@beta.test')->value('tenant_id'));
    }

    public function test_the_last_owner_rule_is_per_tenant(): void
    {
        // Alpha has two owners, beta has one: demoting beta's only owner is refused even though other tenants have owners.
        User::factory()->owner()->inTenant($this->alpha)->create();
        $this->actingAs($this->betaOwner);

        $this->put(route('users.role.update', $this->betaOwner), ['role' => 'chemist'])->assertSessionHasErrors('role');
        $this->assertSame('owner', $this->betaOwner->fresh()->role);
    }

    public function test_every_account_has_a_tenant_and_the_default_install_changes_nothing(): void
    {
        $this->assertNotNull(User::factory()->create()->tenant_id);
        $this->assertSame($this->alpha->id, User::factory()->create()->tenant_id);
        $this->assertSame(config('formula.default_tenant_name'), $this->alpha->name);
    }
}
