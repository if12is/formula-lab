<?php

namespace Tests\Feature\Sync;

use App\Enums\Sync\SyncResolution;
use App\Exceptions\Domain\SyncException;
use App\Models\Formula;
use App\Models\SyncChange;
use App\Models\SyncConflict;
use App\Models\SyncConflictDecision;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Sync\SyncConflictResolveService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsSyncFixtures;
use Tests\TestCase;

/** V-07: a person decides a parked conflict; nothing is resolved by the system; the decision is append-only, needs a reason and reaches the device. */
class SyncConflictResolveTest extends TestCase
{
    use BuildsSyncFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSync(config('formula.default_tenant_name'));
    }

    /** A new formula whose code another formula uses: a conflict on a four-record group. */
    private function codeTakenConflict(): SyncConflict
    {
        ['material' => $a, 'other' => $b] = $this->syncCatalogue();
        Formula::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'F-TAKEN']);
        $formulaId = $this->uuid();
        $versionId = $this->uuid();
        $lines = [$this->lineRow($this->uuid(), $versionId, 1, $a->id, '60'), $this->lineRow($this->uuid(), $versionId, 2, $b->id, '40')];
        $this->push([
            $this->syncEntry('formulas', $formulaId, 'upsert', $this->formulaRow($formulaId, 'F-TAKEN')),
            $this->syncEntry('formula_versions', $versionId, 'upsert', $this->versionRow($versionId, $formulaId, $lines)),
            ...array_map(fn (array $line): array => $this->syncEntry('formula_lines', $line['id'], 'upsert', $line), $lines),
        ])->assertOk()->assertJsonPath('results.0.status', 'conflict');

        return SyncConflict::query()->latest('id')->firstOrFail();
    }

    private function resolve(SyncConflict $conflict, array $body, ?User $user = null)
    {
        return $this->actingAs($user ?? User::factory()->create())->post(route('sync.conflicts.resolve', $conflict), $body);
    }

    public function test_keeping_the_server_changes_no_data_and_records_who_and_why(): void
    {
        $conflict = $this->codeTakenConflict();
        $user = User::factory()->create();

        $this->resolve($conflict, ['decision' => 'keep_server', 'reason' => 'The server one is right'], $user)->assertSessionHas('success');

        $decision = SyncConflictDecision::query()->where('sync_conflict_id', $conflict->id)->firstOrFail();
        $this->assertSame('keep_server', $decision->decision->value);
        $this->assertSame('The server one is right', $decision->reason);
        $this->assertSame($user->id, $decision->user_id);
        $this->assertNull($decision->applied);
        $this->assertSame(1, Formula::query()->count());
    }

    public function test_the_reason_is_required(): void
    {
        $conflict = $this->codeTakenConflict();

        $this->resolve($conflict, ['decision' => 'keep_server', 'reason' => '   '])->assertSessionHasErrors('reason');
        $this->resolve($conflict, ['decision' => 'keep_local'])->assertSessionHasErrors('reason');
        $this->assertSame(0, SyncConflictDecision::query()->count());
    }

    public function test_a_decision_cannot_be_taken_twice_and_cannot_be_edited(): void
    {
        $conflict = $this->codeTakenConflict();
        $this->resolve($conflict, ['decision' => 'keep_server', 'reason' => 'first']);

        $this->resolve($conflict, ['decision' => 'keep_server', 'reason' => 'second'])->assertSessionHas('error', __('sync.errors.already_decided'));
        $this->assertSame(1, SyncConflictDecision::query()->count());

        $this->expectException(QueryException::class);
        SyncConflictDecision::query()->toBase()->where('sync_conflict_id', $conflict->id)->update(['reason' => 'rewritten']);
    }

    public function test_keeping_local_while_the_code_is_still_taken_is_refused_and_decides_nothing(): void
    {
        $conflict = $this->codeTakenConflict();

        $this->resolve($conflict, ['decision' => 'keep_local', 'reason' => 'mine'])->assertSessionHas('error');

        $this->assertSame(0, SyncConflictDecision::query()->count());
        $this->assertSame(1, Formula::query()->count());
    }

    public function test_keeping_local_applies_the_whole_group_through_the_services_once_the_clash_is_gone(): void
    {
        $conflict = $this->codeTakenConflict();
        Formula::query()->where('code', 'F-TAKEN')->delete();

        $this->resolve($conflict, ['decision' => 'keep_local', 'reason' => 'the old one was a duplicate'])->assertSessionHas('success');

        $formula = Formula::query()->findOrFail($conflict->record_id);
        $this->assertSame('F-TAKEN', $formula->code);
        $this->assertCount(2, $formula->versions()->firstOrFail()->lines);
        $decision = SyncConflictDecision::query()->firstOrFail();
        $this->assertNotNull($decision->applied);
        $this->assertNotNull($decision->result_version);
    }

    public function test_a_merge_writes_the_persons_values_and_the_rest_stays_the_devices(): void
    {
        $conflict = $this->codeTakenConflict();

        $this->resolve($conflict, ['decision' => 'merge', 'reason' => 'rename it', 'merge' => ['code' => 'F-MERGED', 'name' => 'Merged name', 'product_type' => 'product_type_a']])->assertSessionHas('success');

        $formula = Formula::query()->findOrFail($conflict->record_id);
        $this->assertSame('F-MERGED', $formula->code);
        $this->assertSame('Merged name', $formula->name);
        $decision = SyncConflictDecision::query()->firstOrFail();
        $this->assertSame('F-MERGED', $decision->merged_row['code']);
        $this->assertSame(2, Formula::query()->count());
    }

    public function test_a_merge_of_a_column_that_is_not_mergeable_is_refused(): void
    {
        $conflict = $this->codeTakenConflict();

        $this->resolve($conflict, ['decision' => 'merge', 'reason' => 'x', 'merge' => ['code' => 'F-X', 'name' => 'n', 'product_type' => 'product_type_a', 'tenant_id' => $this->uuid()]])->assertSessionHas('success');
        $this->assertSame($this->tenant->id, Formula::query()->findOrFail($conflict->record_id)->tenant_id);
    }

    public function test_merged_values_with_another_decision_are_refused(): void
    {
        $conflict = $this->codeTakenConflict();

        $this->expectException(SyncException::class);
        app(SyncConflictResolveService::class)->resolve($conflict, SyncResolution::KeepServer, 'x', ['code' => 'F-X'], null);
    }

    public function test_the_decision_is_queued_for_the_device_that_pushed_and_nobody_else(): void
    {
        $conflict = $this->codeTakenConflict();
        $this->resolve($conflict, ['decision' => 'keep_server', 'reason' => 'x']);

        $change = SyncChange::query()->where('kind', 'resolution')->firstOrFail();
        $this->assertSame($this->device, $change->device_id);
        $pulled = $this->pull(0)->assertOk()->json('resolutions');
        $this->assertCount(1, $pulled);
        $this->assertSame('keep_server', $pulled[0]['decision']);
        $this->assertSame([], $this->pull(0, 'another-device')->assertOk()->json('resolutions'));
    }

    public function test_a_conflict_of_another_tenant_cannot_be_decided_here(): void
    {
        $conflict = SyncConflict::factory()->create(['tenant_id' => Tenant::factory()->create(['name' => 'Other'])->id, 'local_state' => ['root' => 'k', 'entries' => []]]);

        // U-04: another tenant's conflict is not even visible, so it is not found (it used to be refused as forbidden).
        $this->resolve($conflict, ['decision' => 'keep_server', 'reason' => 'x'])->assertNotFound();
    }

    public function test_a_role_that_cannot_see_the_values_cannot_decide(): void
    {
        $conflict = SyncConflict::factory()->create([
            'tenant_id' => $this->tenant->id,
            'table_name' => 'prices',
            'local_state' => ['root' => 'k', 'entries' => [['key' => 'k', 'table' => 'prices', 'record_id' => $this->uuid(), 'op' => 'upsert', 'payload' => ['amount' => '10'], 'base_version' => null]]],
        ]);

        // U-01: only the owner reaches this screen, so the hidden-values case is made by taking the groups off the owner's role.
        config(['field_visibility.roles.owner' => []]);

        $this->resolve($conflict, ['decision' => 'keep_server', 'reason' => 'x'])->assertSessionHas('error', __('sync.errors.hidden_fields'));
        $this->assertSame(0, SyncConflictDecision::query()->count());
    }
}
