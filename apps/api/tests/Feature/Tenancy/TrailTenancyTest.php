<?php

namespace Tests\Feature\Tenancy;

use App\Actions\Assistant\ExpireAssistantConsentsAction;
use App\Actions\Assistant\RecordAssistantConsentEventAction;
use App\Actions\Assistant\RecordAssistantDisclosureAction;
use App\Actions\DataQa\RecordDataQaDecisionAction;
use App\Actions\Sanad\EnqueueSanadMessageAction;
use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Actions\Terms\RecordTermsAcceptanceAction;
use App\Actions\Users\RecordUserAccessEventAction;
use App\Enums\Assistant\AssistantConsentEventType;
use App\Enums\Assistant\AssistantDisclosureOutcome;
use App\Enums\DataQa\DataQaDecisionKind;
use App\Enums\Sanad\SanadOutboxKind;
use App\Enums\UserEventType;
use App\Exceptions\Domain\ImmutableRecordException;
use App\Exceptions\Domain\TenantIsolationException;
use App\Models\AssistantConsentEvent;
use App\Models\AssistantDisclosure;
use App\Models\AuditLog;
use App\Models\DataQaDecision;
use App\Models\DataQaFinding;
use App\Models\Formula;
use App\Models\FormulaLine;
use App\Models\FormulaVersion;
use App\Models\SanadDevice;
use App\Models\SanadOutbox;
use App\Models\Source;
use App\Models\SyncChange;
use App\Models\Tenant;
use App\Models\TermsAcceptance;
use App\Models\TradeMaterial;
use App\Models\User;
use App\Models\UserAccessEvent;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * U-04 (2026-12-10): the append-only trails and the queues that used to be "not scoped" now carry a tenant. Two tenants in one database: neither reads the other's rows, a new row
 * is stamped with the right tenant by whatever wrote it (a signed-in account, an install task with no account, the row it is about), and the append-only guards still hold.
 */
class TrailTenancyTest extends TestCase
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

    public function test_the_audit_trail_takes_the_tenant_of_the_row_it_is_about_and_each_tenant_reads_only_its_own(): void
    {
        $this->actingAs($this->betaOwner);
        $formula = Formula::factory()->create(['tenant_id' => $this->beta->id, 'code' => 'B-AUD']);
        $version = FormulaVersion::factory()->create(['formula_id' => $formula->id]);
        $line = FormulaLine::factory()->create(['formula_version_id' => $version->id]);
        $this->actingAs($this->alphaOwner);
        Formula::factory()->create(['tenant_id' => $this->alpha->id, 'code' => 'A-AUD']);

        $this->assertSame([$this->alpha->id], AuditLog::query()->distinct()->pluck('tenant_id')->all());
        $this->actingAs($this->betaOwner);
        $this->assertSame([$this->beta->id], AuditLog::query()->distinct()->pluck('tenant_id')->all());
        $this->assertTrue(AuditLog::query()->where('table_name', 'formula_lines')->where('record_id', (string) $line->getKey())->exists());
        $this->assertFalse(AuditLog::query()->where('table_name', 'formulas')->where('record_id', $this->alphaFormulaId())->exists());
    }

    public function test_an_audit_row_written_with_no_account_takes_the_tenant_of_its_row_or_else_the_default_tenant(): void
    {
        // The install's own task (artisan, queue, seeder) is not signed in: a child row still lands with its parent's tenant, a shared catalogue row with the Default tenant's.
        $formula = Formula::factory()->create(['tenant_id' => $this->beta->id, 'code' => 'B-CLI']);
        $version = FormulaVersion::factory()->create(['formula_id' => $formula->id]);
        $line = FormulaLine::factory()->create(['formula_version_id' => $version->id]);
        $source = Source::factory()->create(['tenant_id' => null]);

        $audit = fn (string $table, string $id): string => (string) AuditLog::query()->where('table_name', $table)->where('record_id', $id)->value('tenant_id');
        $this->assertSame($this->beta->id, $audit('formula_lines', (string) $line->getKey()));
        $this->assertSame($this->beta->id, $audit('formula_versions', (string) $version->getKey()));
        $this->assertSame($this->alpha->id, $audit('sources', (string) $source->getKey()));
    }

    public function test_the_append_only_guards_still_refuse_a_tenant_audit_row(): void
    {
        $this->actingAs($this->alphaOwner);
        $row = AuditLog::factory()->create();

        $this->assertSame($this->alpha->id, $row->tenant_id);
        $this->expectException(ImmutableRecordException::class);
        $row->update(['reason' => 'tamper']);
    }

    public function test_the_account_trail_belongs_to_the_tenant_of_the_account_it_is_about(): void
    {
        // The actor and the signed-in tenant do not decide: the subject does.
        $this->actingAs($this->alphaOwner);
        $mine = ($this->record())($this->alphaOwner, UserEventType::SignedIn);
        $this->actingAs($this->betaOwner);
        $theirs = ($this->record())($this->betaOwner, UserEventType::RoleChanged, $this->betaOwner);

        $this->assertSame($this->alpha->id, $mine->tenant_id);
        $this->assertSame($this->beta->id, $theirs->tenant_id);
        $this->assertSame([$theirs->id], UserAccessEvent::query()->pluck('id')->all());
        $this->actingAs($this->alphaOwner);
        $this->assertNull(UserAccessEvent::query()->find($theirs->id));
    }

    public function test_a_sign_in_with_nobody_signed_in_yet_still_lands_with_the_account_tenant(): void
    {
        $event = ($this->record())($this->betaOwner, UserEventType::SignedIn);

        $this->assertSame($this->beta->id, $event->tenant_id);
    }

    public function test_a_terms_acceptance_is_the_tenants_own(): void
    {
        $record = app(RecordTermsAcceptanceAction::class);
        $this->actingAs($this->betaOwner);
        $theirs = $record($this->betaOwner, 'sk-b', 'v1', str_repeat('b', 64));
        $this->actingAs($this->alphaOwner);
        $mine = $record($this->alphaOwner, 'sk-a', 'v1', str_repeat('a', 64));
        // A visitor with no account and no session user is the install's (Default tenant's).
        auth()->logout();
        $visitor = $record(null, 'sk-v', 'v1', str_repeat('c', 64));

        $this->assertSame($this->beta->id, $theirs->tenant_id);
        $this->assertSame($this->alpha->id, $mine->tenant_id);
        $this->assertSame($this->alpha->id, $visitor->tenant_id);
        $this->actingAs($this->betaOwner);
        $this->assertSame([$theirs->id], TermsAcceptance::query()->pluck('id')->all());
    }

    public function test_assistant_consent_and_disclosure_records_do_not_cross_tenants(): void
    {
        $this->actingAs($this->alphaOwner);
        $grant = app(RecordAssistantConsentEventAction::class)('sess-a', AssistantConsentEventType::Granted, [], null, $this->alphaOwner->id);
        $sent = app(RecordAssistantDisclosureAction::class)('sess-a', 'chat', [], AssistantDisclosureOutcome::Sent, $this->alphaOwner->id);
        $this->actingAs($this->betaOwner);
        $other = app(RecordAssistantConsentEventAction::class)('sess-b', AssistantConsentEventType::Granted, [], null, $this->betaOwner->id);

        $this->assertSame($this->alpha->id, $grant->tenant_id);
        $this->assertSame($this->alpha->id, $sent->tenant_id);
        $this->assertSame([$other->id], AssistantConsentEvent::query()->pluck('id')->all());
        $this->assertSame(0, AssistantDisclosure::query()->count());
        $this->actingAs($this->alphaOwner);
        $this->assertSame([$sent->id], AssistantDisclosure::query()->pluck('id')->all());
        // Even the same session key read from another tenant finds nothing.
        $this->actingAs($this->betaOwner);
        $this->assertNull(AssistantConsentEvent::query()->where('session_key', 'sess-a')->first());
    }

    public function test_the_expiry_task_closes_a_grant_in_the_tenant_of_the_grant(): void
    {
        $this->actingAs($this->betaOwner);
        $grant = AssistantConsentEvent::factory()->create(['session_key' => 'sess-old', 'occurred_at' => now()->subDay(), 'user_id' => null]);
        auth()->logout();

        $this->assertSame(1, app(ExpireAssistantConsentsAction::class)());

        $closing = AssistantConsentEvent::query()->where('session_key', 'sess-old')->where('event', AssistantConsentEventType::Revoked->value)->sole();
        $this->assertSame($this->beta->id, $closing->tenant_id);
        $this->assertSame($grant->tenant_id, $closing->tenant_id);
    }

    public function test_each_tenant_decides_a_finding_of_the_shared_catalogue_on_its_own(): void
    {
        $finding = DataQaFinding::factory()->create(['tenant_id' => null]);
        $decide = app(RecordDataQaDecisionAction::class);

        $this->actingAs($this->alphaOwner);
        $first = $decide($finding, DataQaDecisionKind::Reject, 'alpha checked it', $this->alphaOwner->id, null);
        $this->actingAs($this->betaOwner);
        $this->assertNull(DataQaDecision::query()->where('fingerprint', $finding->fingerprint)->first());
        $second = $decide($finding, DataQaDecisionKind::Reject, 'beta checked it', $this->betaOwner->id, null);

        $this->assertSame($this->alpha->id, $first->tenant_id);
        $this->assertSame($this->beta->id, $second->tenant_id);
        $this->assertSame([$second->id], DataQaDecision::query()->pluck('id')->all());
        // Still one decision per tenant and finding.
        $this->expectException(QueryException::class);
        DB::transaction(fn () => $decide($finding, DataQaDecisionKind::Accept, 'again', $this->betaOwner->id, null));
    }

    public function test_the_sanad_outbox_follows_the_tenant_of_its_device(): void
    {
        $alphaDevice = SanadDevice::factory()->create(['tenant_id' => $this->alpha->id]);
        $betaDevice = SanadDevice::factory()->create(['tenant_id' => $this->beta->id]);
        $this->actingAs($this->alphaOwner);
        $mine = app(EnqueueSanadMessageAction::class)($alphaDevice, SanadOutboxKind::ProductionOrder, ['external_id' => 'po-a'], 'po-a');
        $this->actingAs($this->betaOwner);
        $theirs = app(EnqueueSanadMessageAction::class)($betaDevice, SanadOutboxKind::ProductionOrder, ['external_id' => 'po-b'], 'po-b');

        $this->assertSame([$theirs->id], SanadOutbox::query()->pluck('id')->all());
        $this->assertNull(SanadOutbox::query()->find($mine->id));
        // A tenant cannot queue work on another tenant's device.
        $this->expectException(TenantIsolationException::class);
        app(EnqueueSanadMessageAction::class)($alphaDevice, SanadOutboxKind::ProductionOrder, ['external_id' => 'po-x'], 'po-x');
    }

    public function test_the_sanad_worker_with_no_account_sees_every_tenants_queue(): void
    {
        $alphaDevice = SanadDevice::factory()->create(['tenant_id' => $this->alpha->id]);
        $betaDevice = SanadDevice::factory()->create(['tenant_id' => $this->beta->id]);
        SanadOutbox::factory()->create(['device_id' => $alphaDevice->id]);
        SanadOutbox::factory()->create(['device_id' => $betaDevice->id]);

        $this->assertSame(2, SanadOutbox::query()->count());
        $this->assertSame(1, app(CurrentTenant::class)->runAs($this->beta->id, fn (): int => SanadOutbox::query()->count()));
    }

    public function test_the_sync_feed_is_narrowed_to_the_tenant_and_the_shared_pointers(): void
    {
        DB::table('sync_changes')->delete();
        SyncChange::query()->create(['tenant_id' => $this->alpha->id, 'kind' => 'row', 'table_name' => 'formulas', 'record_id' => (string) Str::uuid(), 'op' => 'upsert']);
        $betaRow = SyncChange::query()->create(['tenant_id' => $this->beta->id, 'kind' => 'row', 'table_name' => 'formulas', 'record_id' => (string) Str::uuid(), 'op' => 'upsert']);
        $shared = SyncChange::query()->create(['tenant_id' => null, 'kind' => 'row', 'table_name' => 'sources', 'record_id' => (string) Str::uuid(), 'op' => 'upsert']);

        $seen = app(CurrentTenant::class)->runAs($this->beta->id, fn (): array => SyncChange::query()->orderBy('seq')->pluck('seq')->all());

        $this->assertSame([$betaRow->seq, $shared->seq], $seen);
        $this->assertSame(3, SyncChange::query()->count());
    }

    public function test_a_resolution_pointer_written_by_a_signed_in_owner_keeps_the_tenant_of_its_conflict(): void
    {
        $this->actingAs($this->betaOwner);
        $row = SyncChange::query()->create(['tenant_id' => $this->beta->id, 'kind' => 'resolution', 'device_id' => 'dev-1', 'decision_id' => 1]);

        $this->assertSame($this->beta->id, $row->tenant_id);
    }

    public function test_the_migration_gives_every_existing_row_its_tenant_and_leaves_the_triggers_on(): void
    {
        $migration = require database_path('migrations/2026_12_10_100000_add_tenant_id_to_trail_tables.php');
        $formula = Formula::factory()->create(['tenant_id' => $this->beta->id, 'code' => 'B-MIG']);
        $this->actingAs($this->alphaOwner);
        AuditLog::factory()->create(['table_name' => 'formulas', 'record_id' => $formula->id, 'actor_id' => null]);
        AuditLog::factory()->create(['table_name' => 'formula_lines', 'record_id' => 'by-actor', 'actor_id' => $this->betaOwner->id]);
        AuditLog::factory()->create(['table_name' => 'substances', 'record_id' => 'nobody', 'actor_id' => null]);
        TermsAcceptance::factory()->create(['user_id' => $this->betaOwner->id]);
        TermsAcceptance::factory()->create(['user_id' => null]);
        $decision = DataQaDecision::factory()->create(['user_id' => null, 'trade_material_id' => TradeMaterial::factory()->create(['tenant_id' => $this->beta->id])->id]);

        // Back to the legacy shape (no column), then forward again on the populated tables.
        $migration->down();
        $migration->up();

        $tenantOf = fn (string $table, string $column, string $value): string => (string) DB::table($table)->where($column, $value)->value('tenant_id');
        $this->assertSame($this->beta->id, $tenantOf('audit_log', 'record_id', $formula->id), 'the row the entry is about');
        $this->assertSame($this->beta->id, $tenantOf('audit_log', 'record_id', 'by-actor'), 'the account that made the change');
        $this->assertSame($this->alpha->id, $tenantOf('audit_log', 'record_id', 'nobody'), 'unknown: the Default tenant');
        $this->assertSame($this->beta->id, DB::table('terms_acceptances')->where('user_id', $this->betaOwner->id)->value('tenant_id'));
        $this->assertSame($this->alpha->id, DB::table('terms_acceptances')->whereNull('user_id')->value('tenant_id'));
        $this->assertSame($this->beta->id, (string) DB::table('data_qa_decisions')->where('id', $decision->id)->value('tenant_id'), 'the material the finding is about');
        $this->assertSame(0, DB::table('audit_log')->whereNull('tenant_id')->count());

        // The append-only triggers are back, and a tamper is still refused by the database.
        $off = DB::select("select c.relname from pg_trigger g join pg_class c on c.oid = g.tgrelid where not g.tgisinternal and g.tgenabled <> 'O' and c.relname in ('audit_log','user_access_events','terms_acceptances','assistant_consent_events','assistant_disclosures','data_qa_decisions')");
        $this->assertSame([], $off);
        $this->expectException(QueryException::class);
        DB::transaction(fn () => DB::table('audit_log')->update(['reason' => 'tamper']));
    }

    private function alphaFormulaId(): string
    {
        return (string) Formula::withoutGlobalScopes()->where('code', 'A-AUD')->value('id');
    }

    private function record(): RecordUserAccessEventAction
    {
        return app(RecordUserAccessEventAction::class);
    }
}
