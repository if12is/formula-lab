<?php

namespace Tests\Feature\Crypto;

use App\Actions\Crypto\RewriteStoredCopiesAction;
use App\Enums\Crypto\StoredCopiesDirection;
use App\Exceptions\Domain\CompositionCryptoException;
use App\Models\FormulaCostApproval;
use App\Models\FormulaProcessStep;
use App\Models\FormulaPublication;
use App\Models\LabMeasurement;
use App\Models\LabTrial;
use App\Models\ProductionBatch;
use App\Models\ProductionOrder;
use App\Models\SanadOutbox;
use App\Models\Tenant;
use App\Services\Crypto\CompositionCipher;
use App\Services\Crypto\TenantKeyring;
use App\Support\Crypto\StoredCopyTargets;
use App\Support\DTOs\StoredCopiesReport;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * U-02 follow-up (OWNER-DECISIONS 23): the stored copies of a formulation are sealed with the tenant key (the same cipher as formula_lines), readable unchanged through the models,
 * and rows saved before are rewritten safely: idempotent, checked before writing, reversible with the key, the table's own guards back on afterwards.
 */
class StoredCopiesEncryptionTest extends TestCase
{
    use RefreshDatabase;

    protected bool $signedInAsOwner = false;

    private const SECRET = 'SECRET-FORMULA-MARKER';

    /** @return array<string, mixed> */
    private function seedCopies(): array
    {
        $order = ProductionOrder::factory()->approved()->create(['snapshot' => ['marker' => self::SECRET, 'zz' => ['b' => 1, 'aa' => [3, 2, 1]], 'a' => 'x']]);
        $batch = ProductionBatch::factory()->create(['production_order_id' => $order->id, 'snapshot' => $order->snapshot]);
        $approval = FormulaCostApproval::factory()->create(['material_prices' => ['m-1' => ['egp_per_kg' => '12.5', 'note' => self::SECRET]]]);
        $publication = FormulaPublication::factory()->create(['cost_approval_id' => $approval->id, 'details' => ['d' => self::SECRET], 'decision' => ['state' => 'ok', 'k' => self::SECRET]]);
        $outbox = SanadOutbox::factory()->create(['payload' => ['external_id' => 'po-1', 'lines' => [['material' => self::SECRET, 'qty' => '5']]]]);
        $trial = LabTrial::factory()->create(['notes' => self::SECRET.' trial']);
        $measurement = LabMeasurement::factory()->create(['lab_trial_id' => $trial->id, 'note' => self::SECRET.' measurement']);
        $step = FormulaProcessStep::factory()->create(['note' => self::SECRET.' step']);

        return compact('order', 'batch', 'approval', 'publication', 'outbox', 'trial', 'measurement', 'step');
    }

    /** What every stored column holds, as the database returns it. */
    private function raw(): string
    {
        $out = [];
        foreach (StoredCopyTargets::all() as $target) {
            $out[$target['table'].'.'.$target['column']] = array_map(fn ($row) => $row->value, DB::select("select t.id, t.{$target['column']}::text as value from {$target['table']} t order by t.id"));
        }

        return json_encode($out, JSON_THROW_ON_ERROR);
    }

    private function rewrite(StoredCopiesDirection $direction, bool $dryRun = false): StoredCopiesReport
    {
        return app(RewriteStoredCopiesAction::class)($direction, $dryRun);
    }

    public function test_new_rows_are_stored_sealed_and_read_back_unchanged(): void
    {
        $rows = $this->seedCopies();

        $raw = $this->raw();
        $this->assertStringNotContainsString(self::SECRET, $raw, 'no stored copy holds the marker in plaintext');
        $this->assertStringContainsString(CompositionCipher::PREFIX, $raw);
        $this->assertSame(self::SECRET, ProductionOrder::query()->findOrFail($rows['order']->id)->snapshot['marker']);
        $this->assertSame(self::SECRET, ProductionBatch::query()->findOrFail($rows['batch']->id)->snapshot['marker']);
        $this->assertSame(self::SECRET, FormulaCostApproval::query()->findOrFail($rows['approval']->id)->material_prices['m-1']['note']);
        $this->assertSame(['state' => 'ok', 'k' => self::SECRET], FormulaPublication::query()->findOrFail($rows['publication']->id)->decision);
        $this->assertSame(self::SECRET, SanadOutbox::query()->findOrFail($rows['outbox']->id)->payload['lines'][0]['material']);
        $this->assertSame(self::SECRET.' trial', LabTrial::query()->findOrFail($rows['trial']->id)->notes);
        $this->assertSame(self::SECRET.' measurement', LabMeasurement::query()->findOrFail($rows['measurement']->id)->note);
        $this->assertSame(self::SECRET.' step', FormulaProcessStep::query()->findOrFail($rows['step']->id)->note);
    }

    public function test_another_tenants_key_cannot_open_a_stored_copy(): void
    {
        $rows = $this->seedCopies();
        $stored = DB::table('sanad_outbox')->where('id', $rows['outbox']->id)->value('payload');
        $other = Tenant::factory()->create();
        $sealed = json_decode((string) $stored, true);

        $this->expectException(CompositionCryptoException::class);
        app(CompositionCipher::class)->open($sealed, (string) $other->id, 'sanad_outbox.payload');
    }

    public function test_opening_then_sealing_rewrites_every_column_idempotently_and_keeps_the_guards_on(): void
    {
        $rows = $this->seedCopies();
        $sealed = $this->raw();
        $expectedOrder = ProductionOrder::query()->findOrFail($rows['order']->id)->snapshot;
        $expectedOutbox = SanadOutbox::query()->findOrFail($rows['outbox']->id)->payload;

        $opened = $this->rewrite(StoredCopiesDirection::Open);
        $this->assertTrue($opened->succeeded());
        $this->assertGreaterThanOrEqual(9, $opened->rewritten);
        $plain = $this->raw();
        $this->assertStringContainsString(self::SECRET, $plain);
        $this->assertStringNotContainsString(CompositionCipher::PREFIX, $plain);
        $this->assertEquals($expectedOrder, json_decode((string) DB::table('production_orders')->where('id', $rows['order']->id)->value('snapshot'), true));
        $this->assertSame(0, $this->rewrite(StoredCopiesDirection::Open)->rewritten, 'opening twice changes nothing the second time');

        // a plain row is refused by the models, never read as plaintext
        $this->expectExceptionObject(CompositionCryptoException::notEncrypted('production_orders.snapshot'));
        try {
            ProductionOrder::query()->findOrFail($rows['order']->id)->snapshot;
        } finally {
            $this->assertGuardsAreBackOn();
            $dry = $this->rewrite(StoredCopiesDirection::Seal, dryRun: true);
            $this->assertGreaterThanOrEqual(9, $dry->pending);
            $this->assertSame(0, $dry->rewritten);
            $this->assertSame($plain, $this->raw(), 'a dry run writes nothing');

            $report = $this->rewrite(StoredCopiesDirection::Seal);
            $this->assertTrue($report->succeeded());
            $this->assertGreaterThanOrEqual(9, $report->rewritten);
            $this->assertStringNotContainsString(self::SECRET, $this->raw());
            $this->assertSame(0, $this->rewrite(StoredCopiesDirection::Seal)->rewritten, 'sealing twice changes nothing the second time');
            $this->assertEquals($expectedOrder, ProductionOrder::query()->findOrFail($rows['order']->id)->snapshot);
            $this->assertEquals($expectedOutbox, SanadOutbox::query()->findOrFail($rows['outbox']->id)->payload);
            $this->assertNotSame($sealed, $this->raw(), 'sealing again uses fresh nonces');
            $this->assertGuardsAreBackOn();
        }
    }

    public function test_a_sealed_order_keeps_its_closed_record_guard(): void
    {
        $rows = $this->seedCopies();
        $this->rewrite(StoredCopiesDirection::Open);
        $this->rewrite(StoredCopiesDirection::Seal);

        $this->expectException(QueryException::class);
        DB::table('lab_measurements')->where('id', $rows['measurement']->id)->update(['unit' => 'changed']);
    }

    public function test_a_rewrite_with_no_master_key_stops_with_a_translated_error_and_changes_nothing(): void
    {
        $rows = $this->seedCopies();
        $this->rewrite(StoredCopiesDirection::Open);
        $before = $this->raw();
        DB::table('tenants')->update(['wrapped_data_key' => null]);
        config(['crypto.master_key' => null, 'crypto.previous_master_keys' => []]);
        app()->forgetInstance(TenantKeyring::class);
        app()->forgetInstance(CompositionCipher::class);
        app()->forgetInstance(RewriteStoredCopiesAction::class);

        try {
            $this->rewrite(StoredCopiesDirection::Seal);
            $this->fail('a rewrite without a master key must stop');
        } catch (CompositionCryptoException $exception) {
            $this->assertNotSame('', $exception->getMessage());
        }
        $this->assertSame($before, $this->raw());
        $this->assertNotNull($rows['order']);
    }

    public function test_the_command_reports_and_reverses(): void
    {
        $this->seedCopies();
        $this->rewrite(StoredCopiesDirection::Open);

        $this->artisan('crypto:encrypt-stored-copies', ['--dry-run' => true])->expectsOutputToContain(__('crypto.command.dry_run'))->assertSuccessful();
        $this->artisan('crypto:encrypt-stored-copies')->expectsOutputToContain(__('crypto.command.stored_ok'))->assertSuccessful();
        $this->assertStringNotContainsString(self::SECRET, $this->raw());
        $this->artisan('crypto:encrypt-stored-copies', ['--open' => true])->assertSuccessful();
        $this->assertStringContainsString(self::SECRET, $this->raw());
    }

    private function assertGuardsAreBackOn(): void
    {
        foreach (['production_orders', 'production_batches', 'lab_measurements', 'formula_process_steps', 'formula_cost_approvals', 'formula_publications', 'sanad_outbox'] as $table) {
            $disabled = DB::selectOne("select count(*) as n from pg_trigger where tgrelid = '{$table}'::regclass and not tgisinternal and tgenabled = 'D'");
            $this->assertSame(0, (int) $disabled->n, "{$table} has a disabled trigger");
        }
    }
}
