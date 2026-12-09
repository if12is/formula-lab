<?php

namespace Tests\Feature\Backup;

use App\Actions\Backup\CreateBackupAction;
use App\Actions\Backup\RestoreBackupAction;
use App\Actions\Backup\VerifyBackupAction;
use App\Exceptions\Domain\CompositionCryptoException;
use App\Models\Formula;
use App\Models\FormulaLine;
use App\Models\Tenant;
use App\Models\TradeMaterial;
use App\Services\Crypto\CompositionCipher;
use App\Services\Crypto\TenantKeyring;
use App\Services\Formula\FormulaVersionService;
use App\Support\Backup\PostgresDriver;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\ExecutableFinder;
use Tests\TestCase;

/**
 * U-02 + U-05 + U-10 end to end, with test keys and the real pg_dump / pg_restore: a tenant's composition is sealed with its key, the whole database is backed up (encrypted
 * with the backup key), restored into a new database, and the restored composition opens with the master key alone (and never without it). Neither the backup file nor the
 * restored table holds the ingredient or its percentage in clear. It builds its own scratch database (migrated, then dropped) so it commits rows without touching the shared test database.
 */
class EncryptedCompositionRestoreTest extends TestCase
{
    protected bool $signedInAsOwner = false;

    private string $directory;

    private PostgresDriver $driver;

    private string $target = '';

    private string $source = '';

    private string $originalDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'pgsql' || (new ExecutableFinder)->find('pg_dump') === null || (new ExecutableFinder)->find('pg_restore') === null) {
            $this->markTestSkipped('pg_dump / pg_restore are not available.');
        }
        $this->driver = new PostgresDriver;
        try {
            $this->driver->databaseExists('postgres');
        } catch (\Throwable) {
            $this->markTestSkipped('The maintenance database is not reachable.');
        }

        $this->originalDatabase = (string) config('database.connections.pgsql.database');
        $this->source = 'fl_u02_src_'.bin2hex(random_bytes(3));
        $this->driver->createDatabase($this->source);
        $this->useDatabase($this->source);
        Artisan::call('migrate', ['--force' => true]);
        $this->directory = sys_get_temp_dir().'/fl-u02-restore-'.bin2hex(random_bytes(6));
        config([
            'backup.path' => $this->directory,
            'backup.encryption_key' => base64_encode(random_bytes(32)),
            'backup.key_tables' => ['tenants', 'formulas', 'formula_versions', 'formula_lines'],
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->originalDatabase)) {
            config(['database.connections.pgsql.database' => $this->originalDatabase]);
            DB::purge('pgsql');
        }
        foreach ([$this->target, $this->source] as $database) {
            if ($database !== '') {
                $this->driver->dropDatabase($database);
            }
        }
        (new Filesystem)->deleteDirectory($this->directory ?? '/nonexistent');
        parent::tearDown();
    }

    private function pdo(string $database): \PDO
    {
        $config = config('database.connections.pgsql');

        return new \PDO(sprintf('pgsql:host=%s;port=%s;dbname=%s', $config['host'], $config['port'], $database), $config['username'], $config['password'], [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
    }

    private function useDatabase(string $database): void
    {
        config(['database.connections.pgsql.database' => $database]);
        DB::purge('pgsql');
        DB::reconnect('pgsql');
        app(TenantKeyring::class)->flush();
    }

    public function test_a_restored_database_opens_its_sealed_composition_with_the_master_key_and_only_with_it(): void
    {
        $formula = Formula::factory()->create();
        $secret = TradeMaterial::factory()->create(['trade_name' => 'Zephyrine Secret Surfactant']);
        $version = app(FormulaVersionService::class)->createVersion($formula, [
            ['trade_material_id' => $secret->id, 'percent_ww' => '17.250', 'phase' => 'A', 'addition_temp_c' => '65.5'],
        ], null);
        $hash = $version->hash;
        $wrapped = (string) Tenant::query()->whereKey($formula->tenant_id)->value('wrapped_data_key');
        $this->assertNotSame('', $wrapped);

        // The backup is one encrypted file: neither the key nor the percentage nor the ingredient id is readable in it.
        $manifest = app(CreateBackupAction::class)($this->source);
        $path = $this->directory.'/'.$manifest->file;
        app(VerifyBackupAction::class)($path);
        $file = (string) file_get_contents($path);
        $this->assertStringNotContainsString('17.250', $file);
        $this->assertStringNotContainsString($secret->id, $file);
        $this->assertStringNotContainsString($wrapped, $file);
        $this->assertSame(1, $manifest->tables['formula_lines']);

        $this->target = 'fl_u02_restored_'.bin2hex(random_bytes(3));
        $report = app(RestoreBackupAction::class)($path, $this->target);
        $this->assertTrue($report->allMatch());

        // In the restored database the composition columns are still ciphertext...
        $raw = $this->pdo($this->target)->query('select trade_material_id, percent_ww, addition_temp_c from formula_lines')->fetch(\PDO::FETCH_ASSOC);
        foreach ($raw as $column => $value) {
            $this->assertStringStartsWith(CompositionCipher::PREFIX, $value, $column);
        }

        // ...and they open with the master key from the environment, to exactly what was saved, with the same version hash.
        $this->useDatabase($this->target);
        $line = FormulaLine::query()->where('formula_version_id', $version->id)->firstOrFail();
        $this->assertSame($secret->id, $line->trade_material_id);
        $this->assertSame('17.250', $line->percent_ww);
        $this->assertSame('65.5', $line->addition_temp_c);
        $this->assertSame($hash, $line->formulaVersion->fresh()->hash);
        $this->assertTrue($line->formulaVersion->fresh()->verifyHash());

        // Without the master key (a stolen backup plus the backup key, but not APP_MASTER_KEY) the composition stays shut.
        config(['crypto.master_key' => 'base64:'.base64_encode(random_bytes(32))]);
        app(TenantKeyring::class)->flush();
        $this->assertThrowsException(CompositionCryptoException::class, fn () => FormulaLine::query()->where('formula_version_id', $version->id)->firstOrFail()->percent_ww);
    }
}
