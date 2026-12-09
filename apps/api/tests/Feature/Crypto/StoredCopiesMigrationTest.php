<?php

namespace Tests\Feature\Crypto;

use App\Exceptions\Domain\CompositionCryptoException;
use App\Models\ProductionOrder;
use App\Models\SanadOutbox;
use App\Services\Crypto\CompositionCipher;
use App\Services\Crypto\TenantKeyring;
use App\Support\Backup\PostgresDriver;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\ExecutableFinder;
use Tests\TestCase;

/**
 * U-02 follow-up: the migration that seals existing rows, run on a SCRATCH database (created, migrated, dropped here): down() opens every sealed value with the key, up() seals them again,
 * a second up() changes nothing, and with rows but no master key up() stops and leaves the rows as they were.
 */
class StoredCopiesMigrationTest extends TestCase
{
    protected bool $signedInAsOwner = false;

    private PostgresDriver $driver;

    private string $scratch = '';

    private string $originalDatabase = '';

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'pgsql' || (new ExecutableFinder)->find('pg_dump') === null) {
            $this->markTestSkipped('PostgreSQL tools are not available.');
        }
        $this->driver = new PostgresDriver;
        $this->originalDatabase = (string) config('database.connections.pgsql.database');
        $this->scratch = 'fl_u02_mig_'.bin2hex(random_bytes(3));
        $this->driver->createDatabase($this->scratch);
        $this->useDatabase($this->scratch);
        Artisan::call('migrate', ['--force' => true]);
    }

    protected function tearDown(): void
    {
        if ($this->originalDatabase !== '') {
            $this->useDatabase($this->originalDatabase);
        }
        if ($this->scratch !== '') {
            $this->driver->dropDatabase($this->scratch);
        }
        parent::tearDown();
    }

    private function useDatabase(string $database): void
    {
        config(['database.connections.pgsql.database' => $database]);
        DB::purge('pgsql');
        DB::reconnect('pgsql');
        app(TenantKeyring::class)->flush();
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_12_09_200000_encrypt_stored_formulation_copies.php');
    }

    private function rawSnapshot(string $id): string
    {
        return (string) DB::table('production_orders')->where('id', $id)->value('snapshot');
    }

    public function test_down_opens_up_seals_and_a_second_up_changes_nothing(): void
    {
        $order = ProductionOrder::factory()->approved()->create(['snapshot' => ['marker' => 'M-1', 'n' => 5]]);
        $outbox = SanadOutbox::factory()->create(['payload' => ['marker' => 'M-2']]);
        $this->assertStringContainsString(CompositionCipher::PREFIX, $this->rawSnapshot($order->id));

        $this->migration()->down();
        $this->assertEquals(['marker' => 'M-1', 'n' => 5], json_decode($this->rawSnapshot($order->id), true));
        $this->assertSame(['marker' => 'M-2'], json_decode((string) DB::table('sanad_outbox')->where('id', $outbox->id)->value('payload'), true));

        $this->migration()->up();
        $sealed = $this->rawSnapshot($order->id);
        $this->assertStringNotContainsString('M-1', $sealed);
        $this->assertEquals(['marker' => 'M-1', 'n' => 5], ProductionOrder::query()->findOrFail($order->id)->snapshot);

        $this->migration()->up();
        $this->assertSame($sealed, $this->rawSnapshot($order->id), 'a second run leaves sealed rows byte-identical');
    }

    public function test_up_on_an_empty_database_needs_no_key(): void
    {
        config(['crypto.master_key' => null, 'crypto.previous_master_keys' => []]);

        $this->migration()->up();

        $this->assertSame(0, DB::table('production_orders')->count());
    }

    public function test_up_with_rows_and_no_master_key_stops_and_changes_nothing(): void
    {
        $order = ProductionOrder::factory()->approved()->create(['snapshot' => ['marker' => 'M-3']]);
        $this->migration()->down();
        $plain = $this->rawSnapshot($order->id);
        DB::table('tenants')->update(['wrapped_data_key' => null]);
        config(['crypto.master_key' => null, 'crypto.previous_master_keys' => []]);
        app(TenantKeyring::class)->flush();

        try {
            DB::transaction(fn () => $this->migration()->up());
            $this->fail('up() without a master key must stop');
        } catch (CompositionCryptoException $exception) {
            $this->assertNotSame('', $exception->getMessage());
        }
        $this->assertSame($plain, $this->rawSnapshot($order->id));
    }
}
