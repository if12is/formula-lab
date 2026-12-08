<?php

namespace Tests\Feature\Sync;

use App\Models\Formula;
use App\Models\SyncConflict;
use App\Models\SyncConflictDecision;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsSyncFixtures;
use Tests\TestCase;

/** V-07: the conflicts list with its filters and field visibility, the status command and the scheduler. */
class SyncScreenTest extends TestCase
{
    use BuildsSyncFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSync(config('formula.default_tenant_name'));
    }

    /** @param  array<string, mixed>  $attributes */
    private function conflict(array $attributes = []): SyncConflict
    {
        $id = $this->uuid();

        return SyncConflict::factory()->create([
            'tenant_id' => $this->tenant->id,
            'record_id' => $id,
            'local_state' => ['root' => 'k', 'entries' => [['key' => 'k', 'table' => 'formulas', 'record_id' => $id, 'op' => 'upsert', 'payload' => $this->formulaRow($id, 'F-'.substr($id, 0, 4)), 'base_version' => null]]],
            'server_state' => ['rows' => [['table' => 'formulas', 'record_id' => $id, 'row' => [...$this->formulaRow($id, 'F-X'), 'name' => 'Server name']]]],
            ...$attributes,
        ]);
    }

    public function test_the_list_shows_both_sides_the_changed_columns_and_the_open_state(): void
    {
        $conflict = $this->conflict(['device_id' => 'dev-a']);

        $this->actingAs(User::factory()->create())->get(route('sync.conflicts.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Sync/Conflicts')
            ->has('list.rows', 1)
            ->where('list.rows.0.id', $conflict->id)
            ->where('list.rows.0.state', 'open')
            ->where('list.rows.0.decidable', true)
            ->where('list.rows.0.records.0.server.name', 'Server name')
            ->where('list.rows.0.records.0.changed', fn ($changed) => in_array('name', $changed->all(), true))
            ->where('status.open_conflicts', 1));
    }

    public function test_filters_by_state_device_and_reason_and_search(): void
    {
        $open = $this->conflict(['device_id' => 'dev-a']);
        $decided = $this->conflict(['device_id' => 'dev-b']);
        SyncConflictDecision::factory()->create(['sync_conflict_id' => $decided->id]);
        $this->conflict(['device_id' => 'dev-c', 'reason' => 'code_taken']);
        $this->actingAs(User::factory()->create());

        $this->get(route('sync.conflicts.index', ['state' => 'resolved']))->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.id', $decided->id));
        $this->get(route('sync.conflicts.index', ['state' => 'open', 'device_id' => 'dev-a']))->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.id', $open->id));
        $this->get(route('sync.conflicts.index', ['reason' => 'code_taken']))->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.device_id', 'dev-c'));
        $this->get(route('sync.conflicts.index', ['search' => 'dev-b']))->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.id', $decided->id));
        $this->get(route('sync.conflicts.index', ['sort' => 'device', 'dir' => 'asc']))->assertInertia(fn (Assert $page) => $page->has('list.rows', 3)->where('list.rows.0.device_id', 'dev-a'));
    }

    public function test_another_tenants_conflicts_are_not_listed(): void
    {
        $this->conflict();
        SyncConflict::factory()->create(['tenant_id' => Tenant::factory()->create(['name' => 'Rival'])->id, 'local_state' => ['root' => 'k', 'entries' => []]]);

        $this->actingAs(User::factory()->create())->get(route('sync.conflicts.index'))->assertInertia(fn (Assert $page) => $page->has('list.rows', 1));
    }

    public function test_a_role_without_the_cost_group_gets_price_values_blank_and_cannot_decide(): void
    {
        $id = $this->uuid();
        $row = $this->priceRow($id, $this->uuid(), $this->uuid(), '99.5');
        $this->conflict([
            'table_name' => 'prices', 'record_id' => $id,
            'local_state' => ['root' => 'k', 'entries' => [['key' => 'k', 'table' => 'prices', 'record_id' => $id, 'op' => 'upsert', 'payload' => $row, 'base_version' => null]]],
            'server_state' => ['rows' => [['table' => 'prices', 'record_id' => $id, 'row' => [...$row, 'amount' => '77.7']]]],
        ]);

        // U-01: only the owner reaches this screen, so a role without the groups is made by taking them off the owner's role.
        $groups = config('field_visibility.roles.owner');
        config(['field_visibility.roles.owner' => []]);
        $response = $this->get(route('sync.conflicts.index'))->assertOk();

        $this->assertStringNotContainsString('99.5', $response->getContent());
        $this->assertStringNotContainsString('77.7', $response->getContent());
        $response->assertInertia(fn (Assert $page) => $page->where('list.rows.0.decidable', false)->where('list.rows.0.hidden_for_you', true)->where('list.rows.0.records.0.local.amount', null)->where('list.rows.0.mergeable', null));

        config(['field_visibility.roles.owner' => $groups]);
        $this->get(route('sync.conflicts.index'))->assertInertia(fn (Assert $page) => $page->where('list.rows.0.records.0.local.amount', '99.5')->where('list.rows.0.decidable', true));
    }

    public function test_the_status_command_reports_the_feed_head_and_open_conflicts(): void
    {
        $this->conflict();
        Formula::factory()->create(['tenant_id' => $this->tenant->id]);

        $this->artisan('sync:status', ['--json' => true])->assertSuccessful()->expectsOutputToContain('"open_conflicts": 1');
        $this->artisan('sync:status')->assertSuccessful()->expectsOutputToContain(__('sync.command.conflicts', ['open' => 1, 'resolved' => 0]));
    }

    public function test_the_status_line_is_scheduled_only_when_an_interval_is_configured(): void
    {
        $scheduled = fn (): array => array_filter(app(Schedule::class)->events(), fn ($event): bool => str_contains((string) $event->command, 'sync:status'));

        $this->assertSame([], $scheduled(), 'null interval = no basis = not scheduled');
        $this->assertNull(config('sync.status_log_every_minutes'));
    }
}
