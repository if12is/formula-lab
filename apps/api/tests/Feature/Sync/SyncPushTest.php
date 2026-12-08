<?php

namespace Tests\Feature\Sync;

use App\Models\Formula;
use App\Models\FormulaVersion;
use App\Models\Price;
use App\Models\SyncConflict;
use App\Models\SyncEntry;
use App\Models\Tenant;
use App\Services\Formula\FormulaVersionService;
use App\Support\Sync\SyncStateReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsSyncFixtures;
use Tests\TestCase;

/** V-07: the push endpoint applies a batch through the services, exactly once per idempotency key, and parks conflicts instead of resolving them. */
class SyncPushTest extends TestCase
{
    use BuildsSyncFixtures, RefreshDatabase;

    /** The desktop sync endpoint authenticates by the signed licence, with no signed-in account: the test makes its requests the same way. */
    protected bool $signedInAsOwner = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSync();
    }

    /** @return array{items: list<array<string, mixed>>, formula: string, version: string} */
    private function newFormulaBatch(string $code = 'F-OFF-1', int $lineCount = 2): array
    {
        ['material' => $a, 'other' => $b] = $this->syncCatalogue();
        $formulaId = $this->uuid();
        $versionId = $this->uuid();
        $lines = [
            $this->lineRow($this->uuid(), $versionId, 1, $a->id, '60'),
            $this->lineRow($this->uuid(), $versionId, 2, $b->id, '40'),
        ];
        $lines = array_slice($lines, 0, $lineCount);
        $items = [
            $this->syncEntry('formulas', $formulaId, 'upsert', $this->formulaRow($formulaId, $code)),
            $this->syncEntry('formula_versions', $versionId, 'upsert', $this->versionRow($versionId, $formulaId, $lines)),
            ...array_map(fn (array $line): array => $this->syncEntry('formula_lines', $line['id'], 'upsert', $line), $lines),
        ];

        return ['items' => $items, 'formula' => $formulaId, 'version' => $versionId];
    }

    public function test_a_new_formula_with_its_version_and_lines_is_applied_through_the_services(): void
    {
        $batch = $this->newFormulaBatch();

        $response = $this->push($batch['items'])->assertOk();

        $this->assertSame(['applied', 'applied', 'applied', 'applied'], array_column($response->json('results'), 'status'));
        $this->assertSame($batch['items'][0]['idempotency_key'], $response->json('results.0.idempotency_key'));
        $formula = Formula::query()->findOrFail($batch['formula']);
        $this->assertSame($this->tenant->id, $formula->tenant_id);
        $version = FormulaVersion::query()->findOrFail($batch['version']);
        $this->assertSame(1, $version->version);
        $this->assertTrue($version->verifyHash());
        $this->assertCount(2, $version->lines);
        $this->assertSame('60', $version->lines[0]->percent_ww);
        $this->assertSame(4, SyncEntry::query()->count());
        $this->assertNotNull($response->json('results.0.server_version'));
    }

    public function test_replaying_a_batch_applies_nothing_again_and_says_duplicate(): void
    {
        $batch = $this->newFormulaBatch();
        $this->push($batch['items'])->assertOk();
        $auditBefore = \DB::table('audit_log')->count();

        $replay = $this->push($batch['items'])->assertOk();

        $this->assertSame(['duplicate', 'duplicate', 'duplicate', 'duplicate'], array_column($replay->json('results'), 'status'));
        $this->assertSame(['applied', 'applied', 'applied', 'applied'], array_column($replay->json('results'), 'original_status'));
        $this->assertSame(1, Formula::query()->count());
        $this->assertSame(1, FormulaVersion::query()->count());
        $this->assertSame(4, SyncEntry::query()->count());
        $this->assertSame($auditBefore, \DB::table('audit_log')->count());
        $this->assertNotNull($replay->json('results.0.server_version'));
    }

    public function test_the_same_key_twice_in_one_batch_is_applied_once(): void
    {
        ['material' => $m, 'source' => $s] = $this->syncCatalogue();
        $entry = $this->syncEntry('prices', $this->uuid(), 'upsert', null);
        $row = $this->priceRow($this->uuid(), $m->id, $s->id);
        $entry = $this->syncEntry('prices', $row['id'], 'upsert', $row);

        $response = $this->push([$entry, $entry])->assertOk();

        $this->assertSame(['applied', 'duplicate'], array_column($response->json('results'), 'status'));
        $this->assertSame(1, Price::query()->count());
    }

    public function test_a_price_is_added_through_the_price_service_with_its_own_id_tenant_and_source(): void
    {
        ['material' => $m, 'source' => $s] = $this->syncCatalogue();
        $row = $this->priceRow($this->uuid(), $m->id, $s->id, '12.5');

        $this->push([$this->syncEntry('prices', $row['id'], 'upsert', $row)])->assertOk()->assertJsonPath('results.0.status', 'applied');

        $price = Price::query()->findOrFail($row['id']);
        $this->assertSame($this->tenant->id, $price->tenant_id);
        $this->assertSame('12.5', rtrim(rtrim($price->amount, '0'), '.') === '12.5' ? '12.5' : $price->amount);
        $this->assertSame($s->id, $price->source_id);
        $this->assertSame('L2_supplier_tds', $price->confidence->value);
    }

    public function test_a_formula_code_another_formula_uses_is_a_conflict_and_nothing_is_written(): void
    {
        Formula::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'F-TAKEN']);
        $batch = $this->newFormulaBatch('F-TAKEN');

        $response = $this->push($batch['items'])->assertOk();

        $this->assertSame(['conflict', 'conflict', 'conflict', 'conflict'], array_column($response->json('results'), 'status'));
        $this->assertSame('code_taken', $response->json('results.0.reason'));
        $conflictId = $response->json('results.0.conflict_id');
        $this->assertSame([$conflictId], array_values(array_unique(array_column($response->json('results'), 'conflict_id'))));
        $this->assertSame(1, Formula::query()->count());
        $this->assertSame(0, FormulaVersion::query()->count());
        $conflict = SyncConflict::query()->findOrFail($conflictId);
        $this->assertSame($this->device, $conflict->device_id);
        $this->assertSame('formulas', $conflict->table_name);
        $this->assertCount(4, $conflict->local_state['entries']);
        $this->assertNotEmpty($conflict->server_state['rows']);
        $this->assertNull($conflict->decision);
    }

    public function test_a_stale_base_version_on_an_existing_record_is_a_conflict_with_both_sides(): void
    {
        $formula = Formula::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'F-1', 'name' => 'Server name']);
        $current = $this->versionOfRow($this->serverRow('formulas', $formula->id));
        $row = $this->formulaRow($formula->id, 'F-1');
        $row['name'] = 'Device name';
        $response = $this->push([$this->syncEntry('formulas', $formula->id, 'upsert', $row, hash('sha256', 'an older version'))])->assertOk();

        $response->assertJsonPath('results.0.status', 'conflict')->assertJsonPath('results.0.reason', 'base_version_mismatch')
            ->assertJsonPath('results.0.server_version', $current)->assertJsonPath('results.0.server_row.name', 'Server name');
        $this->assertSame('Server name', $formula->fresh()->name);
    }

    public function test_an_up_to_date_edit_of_an_existing_formula_is_rejected_because_the_server_does_not_edit_in_place(): void
    {
        $formula = Formula::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'F-1']);
        $current = $this->versionOfRow($this->serverRow('formulas', $formula->id));
        $row = $this->formulaRow($formula->id, 'F-1');
        $row['name'] = 'Device name';

        $this->push([$this->syncEntry('formulas', $formula->id, 'upsert', $row, $current)])->assertOk()
            ->assertJsonPath('results.0.status', 'rejected')->assertJsonPath('results.0.reason', 'immutable_on_server');
    }

    public function test_a_second_version_with_a_number_the_server_already_has_is_a_conflict(): void
    {
        ['material' => $a] = $this->syncCatalogue();
        $formula = Formula::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'F-1']);
        $first = app(FormulaVersionService::class)->createVersion($formula, [['trade_material_id' => $a->id, 'percent_ww' => '100']], null);
        app(FormulaVersionService::class)->createVersion($formula, [['trade_material_id' => $a->id, 'percent_ww' => '90'], ['trade_material_id' => $a->id, 'percent_ww' => '10']], 'server edit');
        $versionId = $this->uuid();
        $line = $this->lineRow($this->uuid(), $versionId, 1, $a->id, '95');
        $row = $this->versionRow($versionId, $formula->id, [$line], 2, 'device edit', $first->id);

        $response = $this->push([
            $this->syncEntry('formula_versions', $versionId, 'upsert', $row),
            $this->syncEntry('formula_lines', $line['id'], 'upsert', $line),
        ])->assertOk();

        $response->assertJsonPath('results.0.status', 'conflict')->assertJsonPath('results.0.reason', 'version_number_taken');
        $this->assertSame(2, FormulaVersion::query()->count());
    }

    public function test_a_draft_version_for_an_existing_formula_is_applied_with_the_next_number_and_a_matching_hash(): void
    {
        ['material' => $a] = $this->syncCatalogue();
        $formula = Formula::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'F-1']);
        $first = app(FormulaVersionService::class)->createVersion($formula, [['trade_material_id' => $a->id, 'percent_ww' => '100']], null);
        $versionId = $this->uuid();
        $line = $this->lineRow($this->uuid(), $versionId, 1, $a->id, '100');
        $row = $this->versionRow($versionId, $formula->id, [$line], 2, 'tune', $first->id);

        $this->push([
            $this->syncEntry('formula_versions', $versionId, 'upsert', $row),
            $this->syncEntry('formula_lines', $line['id'], 'upsert', $line),
        ])->assertOk()->assertJsonPath('results.0.status', 'applied')->assertJsonPath('results.1.status', 'applied');

        $this->assertSame(2, FormulaVersion::query()->findOrFail($versionId)->version);
    }

    public function test_a_version_whose_hash_does_not_match_its_lines_is_rejected_whole(): void
    {
        $batch = $this->newFormulaBatch();
        $items = $batch['items'];
        $row = $items[1]['payload'];
        $row['hash'] = str_repeat('a', 64);
        $items[1] = $this->syncEntry('formula_versions', $batch['version'], 'upsert', $row);

        $response = $this->push($items)->assertOk();

        $this->assertSame('hash_mismatch', $response->json('results.1.reason'));
        $this->assertSame('group_rejected', $response->json('results.0.reason'));
        $this->assertSame(0, Formula::query()->count());
        $this->assertSame(0, FormulaVersion::query()->count());
    }

    public function test_an_approved_status_from_a_device_is_rejected(): void
    {
        $batch = $this->newFormulaBatch();
        $items = $batch['items'];
        $row = $items[1]['payload'];
        $row['status'] = 'approved';
        $items[1] = $this->syncEntry('formula_versions', $batch['version'], 'upsert', $row);

        $this->push($items)->assertOk()->assertJsonPath('results.1.reason', 'status_not_allowed');
        $this->assertSame(0, Formula::query()->count());
    }

    public function test_rejections_for_table_shape_key_tenant_and_operation(): void
    {
        ['material' => $m, 'source' => $s] = $this->syncCatalogue();
        $price = $this->priceRow($this->uuid(), $m->id, $s->id);
        $badKey = $this->syncEntry('prices', $price['id'], 'upsert', $price);
        $badKey['idempotency_key'] = str_repeat('b', 64);
        $material = ['id' => $this->uuid(), 'trade_name' => 'Hacked'];
        $otherTenant = Tenant::factory()->create();
        $foreignFormula = $this->formulaRow($this->uuid(), 'F-X', $otherTenant->id);
        $unitPrice = $this->priceRow($this->uuid(), $m->id, $s->id);
        $unitPrice['per_unit'] = 'g';
        $deleteFormula = $this->syncEntry('formulas', $this->uuid(), 'delete', null, hash('sha256', 'x'));
        $extra = $this->priceRow($this->uuid(), $m->id, $s->id);
        $extra['surprise'] = 'x';
        $floatLike = $this->priceRow($this->uuid(), $m->id, $s->id);
        $floatLike['amount'] = 'abc';

        $response = $this->push([
            $badKey,
            $this->syncEntry('trade_materials', $material['id'], 'upsert', $material),
            $this->syncEntry('formulas', $foreignFormula['id'], 'upsert', $foreignFormula),
            $this->syncEntry('prices', $unitPrice['id'], 'upsert', $unitPrice),
            $deleteFormula,
            $this->syncEntry('prices', $extra['id'], 'upsert', $extra),
            $this->syncEntry('prices', $floatLike['id'], 'upsert', $floatLike),
        ])->assertOk();

        $this->assertSame(
            ['key_mismatch', 'table_not_syncable', 'tenant_mismatch', 'price_unit_mismatch', 'operation_not_allowed', 'payload_invalid', 'payload_invalid'],
            array_column($response->json('results'), 'reason'),
        );
        $this->assertSame(0, Price::query()->count());
        $this->assertSame(0, Formula::query()->count());
    }

    public function test_one_bad_group_does_not_stop_the_others_in_the_batch(): void
    {
        ['material' => $m, 'source' => $s] = $this->syncCatalogue();
        $good = $this->priceRow($this->uuid(), $m->id, $s->id, '5');
        $bad = $this->priceRow($this->uuid(), $this->uuid(), $s->id, '6'); // a material that does not exist
        $good2 = $this->priceRow($this->uuid(), $m->id, $s->id, '7');

        $response = $this->push([
            $this->syncEntry('prices', $good['id'], 'upsert', $good),
            $this->syncEntry('prices', $bad['id'], 'upsert', $bad),
            $this->syncEntry('prices', $good2['id'], 'upsert', $good2),
        ])->assertOk();

        $this->assertSame(['applied', 'rejected', 'applied'], array_column($response->json('results'), 'status'));
        $this->assertSame('unknown_reference', $response->json('results.1.reason'));
        $this->assertSame(2, Price::query()->count());
    }

    public function test_a_line_without_its_version_in_the_batch_is_rejected_as_incomplete(): void
    {
        ['material' => $a] = $this->syncCatalogue();
        $line = $this->lineRow($this->uuid(), $this->uuid(), 1, $a->id, '100');

        $this->push([$this->syncEntry('formula_lines', $line['id'], 'upsert', $line)])->assertOk()
            ->assertJsonPath('results.0.reason', 'incomplete_group');
    }

    public function test_the_rejection_is_remembered_so_a_replay_answers_duplicate_of_rejected(): void
    {
        ['material' => $m, 'source' => $s] = $this->syncCatalogue();
        $bad = $this->priceRow($this->uuid(), $this->uuid(), $s->id);
        $entry = $this->syncEntry('prices', $bad['id'], 'upsert', $bad);
        $this->push([$entry])->assertJsonPath('results.0.status', 'rejected');

        $this->push([$entry])->assertJsonPath('results.0.status', 'duplicate')->assertJsonPath('results.0.original_status', 'rejected')
            ->assertJsonPath('results.0.reason', 'unknown_reference');
    }

    public function test_a_replayed_conflict_returns_the_same_conflict_and_does_not_open_a_second(): void
    {
        Formula::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'F-TAKEN']);
        $batch = $this->newFormulaBatch('F-TAKEN', 1);
        $first = $this->push($batch['items'])->assertOk();

        $replay = $this->push($batch['items'])->assertOk();

        $this->assertSame('duplicate', $replay->json('results.0.status'));
        $this->assertSame('conflict', $replay->json('results.0.original_status'));
        $this->assertSame($first->json('results.0.conflict_id'), $replay->json('results.0.conflict_id'));
        $this->assertSame(1, SyncConflict::query()->count());
    }

    public function test_strings_reach_the_service_untouched_no_trim_and_no_empty_to_null(): void
    {
        ['material' => $a] = $this->syncCatalogue();
        $formulaId = $this->uuid();
        $row = $this->formulaRow($formulaId, 'F-SP');
        $row['name'] = '  padded name  ';
        $row['tier'] = null;

        $this->push([$this->syncEntry('formulas', $formulaId, 'upsert', $row)])->assertOk()->assertJsonPath('results.0.status', 'applied');

        $this->assertSame('  padded name  ', Formula::query()->findOrFail($formulaId)->name);
    }

    public function test_the_push_shape_is_validated_and_the_batch_size_is_limited(): void
    {
        $this->postJson('/api/sync/push', ['device_id' => $this->device, 'tenant_id' => $this->tenant->id, 'items' => []], $this->syncHeaders())->assertStatus(422);

        config(['sync.max_batch_items' => 1]);
        ['material' => $m, 'source' => $s] = $this->syncCatalogue();
        $one = $this->priceRow($this->uuid(), $m->id, $s->id);
        $two = $this->priceRow($this->uuid(), $m->id, $s->id);
        $this->push([$this->syncEntry('prices', $one['id'], 'upsert', $one), $this->syncEntry('prices', $two['id'], 'upsert', $two)])->assertStatus(422);
    }

    /** @return array<string, string|int|bool|null> */
    private function serverRow(string $table, string $id): array
    {
        return app(SyncStateReader::class)->row($table, $id, $this->tenant->id) ?? [];
    }
}
