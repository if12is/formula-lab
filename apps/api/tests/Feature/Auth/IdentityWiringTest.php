<?php

namespace Tests\Feature\Auth;

use App\Enums\Assistant\AssistantDataCategory;
use App\Enums\FormulaStatus;
use App\Enums\Role;
use App\Models\AssistantConsentEvent;
use App\Models\AssistantDisclosure;
use App\Models\AssistantRequest;
use App\Models\AuditLog;
use App\Models\FormulaVersionTransition;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Assistant\AssistantConsentService;
use App\Services\Formula\FormulaWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsLabFixtures;
use Tests\Concerns\GrantsAssistantConsent;
use Tests\fakes\anthropic\FakeMessagesClient;
use Tests\TestCase;

/** U-01: the signed-in user is the identity written on approvals, override and approver gates, the assistant (user and tenant) and its consent. */
class IdentityWiringTest extends TestCase
{
    use BuildsLabFixtures, GrantsAssistantConsent, RefreshDatabase;

    protected bool $signedInAsOwner = false;

    public function test_approving_a_formula_version_signs_it_with_the_signed_in_user_not_null(): void
    {
        $chemist = User::factory()->withRole(Role::Chemist)->create();
        $version = $this->versionWithLines();
        app(FormulaWorkflowService::class)->sendToLab($version);
        $this->trialWith($version->fresh(), $this->requiredProperties());

        $this->actingAs($chemist)->post(route('formulas.versions.approve', [$version->formula_id, $version->version]), ['comment' => 'Passed the bench'])->assertSessionHas('success');

        $signature = FormulaVersionTransition::query()->where('formula_version_id', $version->id)->where('to_status', FormulaStatus::Approved->value)->firstOrFail();
        $this->assertSame($chemist->id, $signature->signed_by);
    }

    public function test_only_roles_that_manage_formulas_can_approve_a_version(): void
    {
        $version = $this->versionWithLines();

        foreach ([Role::Accountant, Role::Production] as $role) {
            $this->actingAs(User::factory()->withRole($role)->create())->post(route('formulas.versions.approve', [$version->formula_id, $version->version]), [])->assertForbidden();
        }
    }

    public function test_by_default_only_the_owner_may_override_a_decision_or_approve_production(): void
    {
        $this->assertSame(['owner'], config('decisions.override_roles'));
        $this->assertSame(['owner'], config('production.approver_roles'));

        foreach (['decisions.override', 'production.approve'] as $ability) {
            $this->assertTrue(Gate::forUser(User::factory()->withRole(Role::Owner)->create())->allows($ability), "owner {$ability}");
            foreach ([Role::Chemist, Role::Production, Role::Accountant] as $role) {
                $this->assertFalse(Gate::forUser(User::factory()->withRole($role)->create())->allows($ability), "{$role->value} {$ability}");
            }
        }
    }

    public function test_the_owner_can_name_more_roles_in_config_and_nobody_else_gains_the_right(): void
    {
        config(['decisions.override_roles' => ['owner', 'chemist'], 'production.approver_roles' => ['owner', 'chemist']]);

        $this->assertTrue(Gate::forUser(User::factory()->withRole(Role::Chemist)->create())->allows('decisions.override'));
        $this->assertTrue(Gate::forUser(User::factory()->withRole(Role::Chemist)->create())->allows('production.approve'));
        $this->assertFalse(Gate::forUser(User::factory()->withRole(Role::Accountant)->create())->allows('decisions.override'));
    }

    public function test_the_assistant_needs_an_account_and_records_who_asked_and_for_which_tenant(): void
    {
        config(['assistant.enabled' => true]);
        $model = FakeMessagesClient::bind($this->app);
        Http::preventStrayRequests();
        $this->runUnderConsentSession();

        $this->postJson('/api/assistant/ask', ['question' => 'سؤال'])->assertUnauthorized();
        $this->assertSame(0, AssistantRequest::query()->count());

        $chemist = User::factory()->withRole(Role::Chemist)->create();
        $model->replyText('أهلًا');
        $this->actingAs($chemist)->postJson('/api/assistant/ask', ['question' => 'سؤال'])->assertOk();

        $record = AssistantRequest::query()->firstOrFail();
        $this->assertSame($chemist->id, $record->user_id);
        $this->assertSame(Tenant::query()->where('name', config('formula.default_tenant_name'))->value('id'), $record->tenant_id);
    }

    public function test_the_consent_and_the_disclosure_log_carry_the_user(): void
    {
        config(['assistant.enabled' => true]);
        $this->runUnderConsentSession();
        $chemist = User::factory()->withRole(Role::Chemist)->create();

        $this->actingAs($chemist)->postJson('/api/assistant/consent', ['categories' => [AssistantDataCategory::FormulaComposition->value]])->assertOk();

        $this->assertSame($chemist->id, AssistantConsentEvent::query()->firstOrFail()->user_id);

        $this->actingAs($chemist);
        app(AssistantConsentService::class)->disclosed($this->consentKey, 'calculate_formula', [AssistantDataCategory::FormulaComposition]);
        $this->assertSame($chemist->id, AssistantDisclosure::query()->firstOrFail()->user_id);
    }

    public function test_the_audit_log_names_the_signed_in_user(): void
    {
        $chemist = User::factory()->withRole(Role::Chemist)->create();
        $this->actingAs($chemist);

        $version = $this->versionWithLines();

        $this->assertSame($chemist->id, AuditLog::query()->where('table_name', 'formulas')->where('record_id', $version->formula_id)->value('actor_id'));
    }
}
