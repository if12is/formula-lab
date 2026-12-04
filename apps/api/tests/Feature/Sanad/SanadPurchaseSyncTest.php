<?php

namespace Tests\Feature\Sanad;

use App\Exceptions\Domain\SanadIntegrationException;
use App\Models\SanadPurchaseLine;
use App\Models\SanadRef;
use App\Models\SanadSupplier;
use App\Models\SanadSyncCursor;
use App\Services\Sanad\SanadPurchaseSyncService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\fakes\sanad\SanadFake;

/**
 * G-06: Sanad's suppliers and purchases read over LAN into the read-only mirror, incrementally: cursors and the newest updated_at are
 * kept per tenant and entity, a tombstone removes a purchase's lines or marks a supplier deleted, and nothing is ever sent to Sanad.
 */
class SanadPurchaseSyncTest extends SanadTestCase
{
    private const SUPPLIER = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';

    private const PRODUCT = '11111111-1111-4111-8111-111111111111';

    private SanadPurchaseSyncService $sync;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        SanadFake::use();
        SanadFake::suppliers([]);
        SanadFake::purchases([]);
        $this->sync = app(SanadPurchaseSyncService::class);
    }

    /** @return array<string, mixed> */
    private function purchase(string $uuid, string $updatedAt = '2026-11-21T09:30:00Z', array $items = []): array
    {
        return SanadFake::purchase(['uuid' => $uuid, 'supplier_uuid' => self::SUPPLIER, 'invoice_number' => 'PUR-'.substr($uuid, 0, 4), 'updated_at' => $updatedAt], $items === [] ? [SanadFake::purchaseItem(['product_uuid' => self::PRODUCT, 'tax_rate' => '14.00'])] : $items);
    }

    public function test_it_reads_the_fixture_suppliers_and_purchases_into_the_mirror_with_refs(): void
    {
        SanadFake::suppliers(SanadFake::fixture('suppliers'));
        SanadFake::purchases(SanadFake::fixture('purchases'));

        $result = $this->sync->pull($this->tenant->id);

        $this->assertSame(0, $result->conflicts);
        $this->assertFalse($result->hasMore);
        $this->assertSame(2, SanadSupplier::query()->where('deleted', false)->count());
        $this->assertSame(1, SanadRef::query()->where('entity_type', 'supplier')->where('deleted_at', '!=', null)->count());
        $line = SanadPurchaseLine::query()->where('sanad_purchase_uuid', 'dddddddd-dddd-4ddd-8ddd-dddddddddddd')->firstOrFail();
        $this->assertSame($this->tenant->id, $line->tenant_id);
        $this->assertSame('PUR-0001', $line->invoice_number);
        $this->assertSame('14.00', $line->tax_rate);
        $this->assertSame('1287.50', $line->unit_cost);
        $this->assertSame('جركن 25 كجم', $line->purchase_uom);
        $this->assertSame(1, SanadRef::query()->where('entity_type', 'purchase')->count());
    }

    public function test_the_suppliers_lot_is_read_when_sanad_sends_it_and_receipt_batch_number_stays_a_separate_field(): void
    {
        SanadFake::purchases([
            $this->purchase('eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee', items: [
                SanadFake::purchaseItem(['uuid' => '31111111-1111-4111-8111-111111111111', 'product_uuid' => self::PRODUCT, 'batch_number' => 'BTH-2026-00001', 'supplier_lot_no' => 'SUP-LOT-9']),
                SanadFake::purchaseItem(['uuid' => '32222222-2222-4222-8222-222222222222', 'product_uuid' => self::PRODUCT, 'batch_number' => 'BTH-2026-00002']),
            ]),
        ]);

        $this->sync->pull($this->tenant->id);

        $withLot = SanadPurchaseLine::query()->findOrFail('31111111-1111-4111-8111-111111111111');
        $without = SanadPurchaseLine::query()->findOrFail('32222222-2222-4222-8222-222222222222');
        $this->assertSame(['BTH-2026-00001', 'SUP-LOT-9'], [$withLot->batch_number, $withLot->supplier_lot_no]);
        $this->assertSame(['BTH-2026-00002', null], [$without->batch_number, $without->supplier_lot_no], 'absent from the payload means null, never the batch number');
    }

    public function test_pulling_twice_changes_nothing_and_the_second_run_asks_only_for_what_changed_since_the_newest_row(): void
    {
        SanadFake::purchases([$this->purchase('d0000000-0000-4000-8000-000000000001', '2026-11-21T09:30:00Z'), $this->purchase('d0000000-0000-4000-8000-000000000002', '2026-11-22T11:00:00Z')]);

        $this->sync->pull($this->tenant->id);
        $cursor = SanadSyncCursor::query()->where('tenant_id', $this->tenant->id)->where('entity', 'purchase')->firstOrFail();
        $this->assertNull($cursor->cursor);
        $this->assertSame('2026-11-22T11:00:00Z', $cursor->updated_since->utc()->format('Y-m-d\TH:i:s\Z'));
        $this->assertSame('ok', $cursor->last_status);

        $this->sync->pull($this->tenant->id);

        $this->assertSame(2, SanadPurchaseLine::query()->count());
        $this->assertSame(2, SanadRef::query()->where('entity_type', 'purchase')->count());
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/purchases') && str_contains($request->url(), 'updated_since=2026-11-22T11%3A00%3A00Z'));
    }

    public function test_full_ignores_where_the_last_run_stopped(): void
    {
        SanadFake::purchases([$this->purchase('d0000000-0000-4000-8000-000000000001', '2026-11-21T09:30:00Z')]);
        $this->sync->pull($this->tenant->id);
        Http::fake();
        SanadFake::use();
        SanadFake::suppliers([]);
        SanadFake::purchases([]);

        $this->sync->pull($this->tenant->id, full: true);

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'updated_since'));
    }

    public function test_a_tombstone_removes_the_purchase_lines_and_marks_the_supplier_deleted(): void
    {
        SanadFake::suppliers([SanadFake::supplier(['uuid' => self::SUPPLIER, 'name' => 'Chem Co'])]);
        SanadFake::purchases([$this->purchase('d0000000-0000-4000-8000-000000000001')]);
        $this->sync->pull($this->tenant->id);
        $this->assertSame(1, SanadPurchaseLine::query()->count());

        SanadFake::suppliers([SanadFake::tombstone(self::SUPPLIER, '2026-11-23T10:00:00Z')]);
        SanadFake::purchases([SanadFake::tombstone('d0000000-0000-4000-8000-000000000001', '2026-11-23T10:00:00Z')]);
        $this->sync->pull($this->tenant->id);

        $this->assertSame(0, SanadPurchaseLine::query()->count());
        $this->assertTrue(SanadSupplier::query()->findOrFail(self::SUPPLIER)->deleted);
    }

    public function test_a_run_cut_short_by_the_page_limit_continues_from_its_cursor(): void
    {
        // The suppliers feed takes the first page, so the purchases get one of their two.
        config(['sanad.client.max_pages_per_pull' => 2]);
        SanadFake::purchasePages([[$this->purchase('d0000000-0000-4000-8000-000000000001')], [$this->purchase('d0000000-0000-4000-8000-000000000002', '2026-11-22T09:30:00Z')]]);

        $first = $this->sync->pull($this->tenant->id);

        $this->assertTrue($first->hasMore);
        $this->assertSame(1, SanadPurchaseLine::query()->count());
        $this->assertSame('page-2', SanadSyncCursor::query()->where('entity', 'purchase')->firstOrFail()->cursor);

        config(['sanad.client.max_pages_per_pull' => 50]);
        $second = $this->sync->pull($this->tenant->id);

        $this->assertFalse($second->hasMore);
        $this->assertSame(2, SanadPurchaseLine::query()->count());
        $this->assertNull(SanadSyncCursor::query()->where('entity', 'purchase')->firstOrFail()->cursor);
    }

    public function test_a_failing_page_keeps_the_cursor_and_records_the_failure(): void
    {
        SanadFake::purchases([$this->purchase('d0000000-0000-4000-8000-000000000001')]);
        $this->sync->pull($this->tenant->id);
        $before = SanadSyncCursor::query()->where('entity', 'purchase')->firstOrFail()->updated_since;

        SanadFake::fail('purchases', 401, 'Unauthorized');

        try {
            $this->sync->pull($this->tenant->id);
            $this->fail('A refused read must surface.');
        } catch (SanadIntegrationException) {
            // expected
        }

        $state = SanadSyncCursor::query()->where('entity', 'purchase')->firstOrFail();
        $this->assertSame('failed', $state->last_status);
        $this->assertEquals($before, $state->updated_since);
        $this->assertSame(1, SanadPurchaseLine::query()->count());
    }

    public function test_the_mirror_keeps_no_bank_or_contact_fields_and_nothing_is_ever_written_to_sanad(): void
    {
        SanadFake::suppliers([SanadFake::supplier(['uuid' => self::SUPPLIER, 'phone' => '0100', 'email' => 'a@b.c', 'address' => 'x', 'iban' => 'EG00', 'bank_account' => '1', 'balance' => '900.00'])]);
        SanadFake::purchases([$this->purchase('d0000000-0000-4000-8000-000000000001')]);

        $this->sync->pull($this->tenant->id);

        $this->assertSame(['uuid', 'tenant_id', 'code', 'name', 'name_en', 'tax_number', 'payment_terms', 'is_active', 'updated_at', 'deleted', 'synced_at'], array_keys(SanadSupplier::query()->findOrFail(self::SUPPLIER)->getAttributes()));
        Http::assertNotSent(fn (Request $request) => $request->method() !== 'GET');
    }

    public function test_the_command_reads_for_every_tenant_and_is_a_no_op_until_the_link_is_configured(): void
    {
        SanadFake::purchases([$this->purchase('d0000000-0000-4000-8000-000000000001')]);

        $this->artisan('sanad:sync-purchases', ['--tenant' => $this->tenant->id])->assertSuccessful();
        $this->assertSame(1, SanadPurchaseLine::query()->count());

        config(['sanad.client.base_url' => null]);
        Http::fake();
        $this->artisan('sanad:sync-purchases')->expectsOutput(__('sanad.command.sync_not_configured'))->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_the_command_is_scheduled(): void
    {
        $events = collect(app(Schedule::class)->events())->map(fn ($event) => $event->command);

        $this->assertTrue($events->contains(fn (string $command) => str_contains($command, 'sanad:sync-purchases')));
    }
}
