<?php

namespace Tests\Feature\Sync;

use App\Models\Formula;
use App\Models\SyncChange;
use App\Models\Tenant;
use App\Services\Formula\FormulaVersionService;
use App\Support\Desktop\RecordVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsSyncFixtures;
use Tests\TestCase;

/** V-07: the incremental pull by change sequence. */
class SyncPullTest extends TestCase
{
    use BuildsSyncFixtures, RefreshDatabase;

    /** The desktop sync endpoint authenticates by the signed licence, with no signed-in account: the test makes its requests the same way. */
    protected bool $signedInAsOwner = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSync();
    }

    public function test_since_zero_returns_everything_the_tenant_may_see_and_a_cursor(): void
    {
        ['material' => $m, 'source' => $s] = $this->syncCatalogue();
        $formula = Formula::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'F-1']);

        $response = $this->pull(0)->assertOk();

        $tables = array_values(array_unique(array_column($response->json('changes'), 'table')));
        $this->assertEqualsCanonicalizing(['tenants', 'sources', 'trade_materials', 'formulas'], $tables);
        $this->assertFalse($response->json('has_more'));
        $this->assertSame(0, $response->json('since'));
        $this->assertSame(max(array_column($response->json('changes'), 'seq')), $response->json('cursor'));
        $this->assertSame(1, $response->json('schema_version'));
        $change = collect($response->json('changes'))->firstWhere('record_id', $formula->id);
        $this->assertSame('upsert', $change['op']);
        $this->assertSame(RecordVersion::of($change['row']), $change['version']);
        $this->assertSame('F-1', $change['row']['code']);
    }

    public function test_a_second_pull_with_the_cursor_returns_only_what_changed_since(): void
    {
        $formula = Formula::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'F-1', 'name' => 'Before']);
        $first = $this->pull(0)->assertOk();
        $cursor = $first->json('cursor');

        $this->assertSame([], $this->pull($cursor)->json('changes'));

        $formula->update(['name' => 'After']);
        $second = $this->pull($cursor)->assertOk();

        $this->assertCount(1, $second->json('changes'));
        $this->assertSame('After', $second->json('changes.0.row.name'));
        $this->assertGreaterThan($cursor, $second->json('cursor'));
    }

    public function test_a_delete_is_a_tombstone_and_repeated_edits_collapse_to_the_latest_row(): void
    {
        $formula = Formula::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'F-1']);
        $cursor = $this->pull(0)->json('cursor');

        $formula->update(['name' => 'One']);
        $formula->update(['name' => 'Two']);
        $edited = $this->pull($cursor)->assertOk();
        $this->assertCount(1, $edited->json('changes'));
        $this->assertSame('Two', $edited->json('changes.0.row.name'));

        $cursor = $edited->json('cursor');
        $formula->delete();
        $deleted = $this->pull($cursor)->assertOk();
        $this->assertSame([['seq' => $deleted->json('changes.0.seq'), 'table' => 'formulas', 'record_id' => $formula->id, 'op' => 'delete']], $deleted->json('changes'));
    }

    public function test_the_feed_is_paged_with_has_more_and_a_cursor_that_loses_nothing(): void
    {
        config(['sync.pull_page_size' => 3]);
        foreach (range(1, 8) as $n) {
            Formula::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'F-'.$n]);
        }

        $seen = [];
        $cursor = 0;
        $pages = 0;
        do {
            $page = $this->pull($cursor)->assertOk();
            $pages++;
            foreach ($page->json('changes') as $change) {
                $seen[] = $change['record_id'];
            }
            $cursor = $page->json('cursor');
        } while ($page->json('has_more'));

        $this->assertSame(Formula::query()->count(), count(array_unique(array_intersect($seen, Formula::query()->pluck('id')->all()))));
        $this->assertGreaterThan(2, $pages);
    }

    public function test_changes_made_by_any_write_path_are_recorded_by_the_database_trigger(): void
    {
        $before = SyncChange::query()->count();

        DB::table('sources')->insert(['id' => $this->uuid(), 'tenant_id' => null, 'kind' => 'test', 'title' => 'Raw insert', 'retrieved_at' => '2026-12-01', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame($before + 1, SyncChange::query()->count());
        $this->assertSame('sources', SyncChange::query()->orderByDesc('seq')->value('table_name'));
    }

    public function test_a_since_ahead_of_the_server_asks_for_a_new_snapshot(): void
    {
        $this->pull(999999999)->assertStatus(409)->assertJsonPath('message', __('sync.errors.since_invalid'));
        $this->getJson('/api/sync/pull?since=-1', $this->syncHeaders())->assertStatus(422);
        $this->getJson('/api/sync/pull', $this->syncHeaders())->assertStatus(422);
    }

    public function test_another_tenants_changes_are_not_in_my_feed_but_shared_rows_are(): void
    {
        $other = Tenant::factory()->create(['name' => 'Rival']);
        Formula::factory()->create(['tenant_id' => $other->id, 'code' => 'F-RIVAL']);
        ['source' => $shared] = $this->syncCatalogue();

        $changes = $this->pull(0)->json('changes');

        $this->assertNotContains('F-RIVAL', array_column(array_column(array_filter($changes, fn (array $c): bool => $c['table'] === 'formulas'), 'row'), 'code'));
        $this->assertContains($shared->id, array_column($changes, 'record_id'));
        $this->assertNotContains($other->id, array_column($changes, 'record_id'));
    }

    public function test_the_lines_come_as_plaintext_values_with_their_version_token(): void
    {
        ['material' => $m] = $this->syncCatalogue();
        $formula = Formula::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'F-1']);
        app(FormulaVersionService::class)->createVersion($formula, [['trade_material_id' => $m->id, 'percent_ww' => '100']], null);

        $line = collect($this->pull(0)->json('changes'))->firstWhere('table', 'formula_lines');

        $this->assertSame('100', $line['row']['percent_ww']);
        $this->assertSame($m->id, $line['row']['trade_material_id']);
    }
}
