<?php

namespace Tests\Feature\Tenancy;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Http\Middleware\AuthenticateSanadDevice;
use App\Models\CoaExtraction;
use App\Models\ComplianceRule;
use App\Models\Formula;
use App\Models\FormulaVersion;
use App\Models\PriceList;
use App\Models\RuleSet;
use App\Models\SanadDevice;
use App\Models\SanadPurchaseLine;
use App\Models\Source;
use App\Models\Tenant;
use App\Models\TradeMaterial;
use App\Models\User;
use App\Rules\TenantExists;
use App\Rules\TenantUnique;
use App\Services\Compliance\RuleSetListService;
use App\Support\Coa\LotCoaSql;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * U-04: the one tenant-aware exists / unique rule. A foreign id fails exactly like a missing one (same message, so it cannot be inferred), a shared catalogue row is
 * visible to every tenant, uniqueness is per tenant, and the machine endpoints run narrowed to the tenant of their device.
 */
class TenantRulesTest extends TestCase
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
        $this->alpha = app(EnsureDefaultTenantAction::class)();
        $this->beta = Tenant::factory()->create(['name' => 'Beta Cosmetics']);
        $this->alphaOwner = User::factory()->owner()->inTenant($this->alpha)->create();
        $this->betaOwner = User::factory()->owner()->inTenant($this->beta)->create();
    }

    /** @return array<string, list<string>> */
    private function errorsFor(mixed $rule, mixed $value): array
    {
        return Validator::make(['field' => $value], ['field' => ['required', $rule]])->errors()->toArray();
    }

    public function test_exists_accepts_own_and_shared_rows_and_rejects_another_tenants_row_with_the_missing_message(): void
    {
        $own = Source::factory()->create(['tenant_id' => $this->alpha->id]);
        $shared = Source::factory()->create(['tenant_id' => null]);
        $foreign = Source::factory()->create(['tenant_id' => $this->beta->id]);
        $missing = '00000000-0000-4000-8000-000000000000';
        $this->actingAs($this->alphaOwner);

        $this->assertSame([], $this->errorsFor(new TenantExists(Source::class), $own->id));
        $this->assertSame([], $this->errorsFor(new TenantExists(Source::class), $shared->id));

        $foreignErrors = $this->errorsFor(new TenantExists(Source::class), $foreign->id);
        $missingErrors = $this->errorsFor(new TenantExists(Source::class), $missing);
        $this->assertNotEmpty($foreignErrors);
        $this->assertSame($missingErrors, $foreignErrors);
    }

    public function test_exists_follows_the_parent_for_a_child_table_and_applies_extra_conditions(): void
    {
        $theirs = FormulaVersion::factory()->create(['formula_id' => Formula::factory()->create(['tenant_id' => $this->beta->id])->id]);
        $mine = FormulaVersion::factory()->create(['formula_id' => Formula::factory()->create(['tenant_id' => $this->alpha->id])->id]);
        $this->actingAs($this->alphaOwner);

        $this->assertSame([], $this->errorsFor(new TenantExists(FormulaVersion::class), $mine->id));
        $this->assertNotEmpty($this->errorsFor(new TenantExists(FormulaVersion::class), $theirs->id));

        $material = TradeMaterial::factory()->create(['tenant_id' => $this->alpha->id]);
        $this->assertNotEmpty($this->errorsFor(new TenantExists(TradeMaterial::class, 'id', fn ($query) => $query->where('trade_name', 'no such name')), $material->id));
        $this->assertSame([], $this->errorsFor(new TenantExists(TradeMaterial::class, 'id', fn ($query) => $query->where('trade_name', $material->trade_name)), $material->id));
    }

    public function test_exists_does_not_raise_on_a_malformed_uuid_and_rejects_a_non_scalar(): void
    {
        $this->actingAs($this->alphaOwner);

        $this->assertSame([], Validator::make(['field' => 'not-a-uuid'], ['field' => [new TenantExists(Source::class)]])->errors()->toArray());
        $this->assertNotEmpty($this->errorsFor(new TenantExists(Source::class), ['x']));
    }

    public function test_signed_out_the_question_is_asked_as_the_default_tenant_not_unscoped(): void
    {
        $default = Source::factory()->create(['tenant_id' => $this->alpha->id]);
        $foreign = Source::factory()->create(['tenant_id' => $this->beta->id]);

        $this->assertNull(app(CurrentTenant::class)->id());
        $this->assertSame([], $this->errorsFor(new TenantExists(Source::class), $default->id));
        $this->assertNotEmpty($this->errorsFor(new TenantExists(Source::class), $foreign->id));
    }

    public function test_unique_is_per_tenant_and_does_not_reveal_another_tenants_value(): void
    {
        Formula::factory()->create(['tenant_id' => $this->alpha->id, 'code' => 'SHARED-CODE']);
        $betaFormula = Formula::factory()->create(['tenant_id' => $this->beta->id, 'code' => 'BETA-ONLY']);

        $this->actingAs($this->alphaOwner);
        $this->assertNotEmpty($this->errorsFor(new TenantUnique(Formula::class, 'code'), 'SHARED-CODE'));
        $this->assertSame([], $this->errorsFor(new TenantUnique(Formula::class, 'code'), 'BETA-ONLY'));

        $this->actingAs($this->betaOwner);
        $this->assertSame([], $this->errorsFor(new TenantUnique(Formula::class, 'code'), 'SHARED-CODE'));
        $this->assertSame([], $this->errorsFor(new TenantUnique(Formula::class, 'code', $betaFormula->id), 'BETA-ONLY'));
        $this->assertNotEmpty($this->errorsFor(new TenantUnique(Formula::class, 'code'), 'BETA-ONLY'));
    }

    public function test_unique_ignores_the_row_being_edited_and_honours_extra_conditions(): void
    {
        $list = PriceList::factory()->create(['tenant_id' => $this->alpha->id, 'name' => 'Wholesale']);
        $this->actingAs($this->alphaOwner);

        $this->assertSame([], $this->errorsFor(new TenantUnique(PriceList::class, 'name', $list->id), 'Wholesale'));
        $this->assertNotEmpty($this->errorsFor(new TenantUnique(PriceList::class, 'name'), 'Wholesale'));
        $this->assertSame([], $this->errorsFor(new TenantUnique(PriceList::class, 'name', null, fn ($query) => $query->where('is_active', ! $list->is_active)), 'Wholesale'));
    }

    public function test_a_request_naming_another_tenants_source_gets_the_same_answer_as_a_missing_one(): void
    {
        $formula = Formula::factory()->create(['tenant_id' => $this->alpha->id]);
        $foreign = Source::factory()->create(['tenant_id' => $this->beta->id]);
        $this->actingAs($this->alphaOwner);

        $answer = fn (string $sourceId) => $this->putJson(route('formulas.unit-cost.update', $formula), ['unit_cost' => '10', 'source_id' => $sourceId, 'confidence' => 'L3'])
            ->assertUnprocessable()->json('errors.source_id');

        $this->assertSame($answer('00000000-0000-4000-8000-000000000000'), $answer($foreign->id));
    }

    public function test_the_sanad_device_endpoint_runs_narrowed_to_the_tenant_of_the_device(): void
    {
        $token = 'device-token-'.str_repeat('a', 20);
        $device = SanadDevice::factory()->create(['tenant_id' => $this->beta->id, 'token_hash' => SanadDevice::hashToken($token), 'abilities' => ['outbox:read']]);
        $request = Request::create('/api/sanad/v1/outbox', 'GET', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);

        $seen = [];
        $response = app(AuthenticateSanadDevice::class)->handle($request, function () use (&$seen): Response {
            $seen[] = app(CurrentTenant::class)->id();

            return new Response('ok');
        });

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame([$device->tenant_id], $seen);
        $this->assertNull(app(CurrentTenant::class)->id(), 'the narrowing ends with the request');
    }

    public function test_the_product_type_options_of_the_rule_filter_hide_another_tenants_rules(): void
    {
        $mine = RuleSet::factory()->create(['tenant_id' => $this->alpha->id]);
        ComplianceRule::factory()->create(['rule_set_id' => $mine->id, 'rule' => ['id' => 'r-mine', 'scope' => ['productTypes' => ['mine_type']]]]);
        $theirs = RuleSet::factory()->create(['tenant_id' => $this->beta->id]);
        ComplianceRule::factory()->create(['rule_set_id' => $theirs->id, 'rule' => ['id' => 'r-theirs', 'scope' => ['productTypes' => ['theirs_type']]]]);

        $this->actingAs($this->alphaOwner);
        $values = array_column(app(RuleSetListService::class)->productTypeOptions(), 'value');

        $this->assertContains('mine_type', $values);
        $this->assertNotContains('theirs_type', $values);
    }

    public function test_the_probable_certificate_match_never_reaches_another_tenants_certificate(): void
    {
        $productUuid = '44444444-4444-4444-8444-444444444444';
        $material = TradeMaterial::factory()->create(['tenant_id' => $this->alpha->id, 'sanad_product_uuid' => $productUuid]);
        $foreignMaterial = TradeMaterial::factory()->create(['tenant_id' => $this->beta->id, 'sanad_product_uuid' => $productUuid]);
        $line = SanadPurchaseLine::factory()->create(['tenant_id' => $this->alpha->id, 'sanad_product_uuid' => $productUuid, 'supplier_lot_no' => 'LOT-X']);
        CoaExtraction::factory()->create(['tenant_id' => $this->beta->id, 'trade_material_id' => $foreignMaterial->id, 'lot_no' => 'lot-x']);

        $link = fn (): ?string => DB::table('sanad_purchase_lines')->where('sanad_uuid', $line->sanad_uuid)->selectRaw(LotCoaSql::link('sanad_purchase_lines').' as coa_link')->value('coa_link');

        $this->assertNull($link(), 'a certificate of another tenant with the same lot is not a match');
        CoaExtraction::factory()->create(['tenant_id' => $this->alpha->id, 'trade_material_id' => $material->id, 'lot_no' => 'lot-x']);
        $this->assertSame('probable', $link());
    }
}
