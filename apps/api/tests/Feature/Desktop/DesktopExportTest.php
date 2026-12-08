<?php

namespace Tests\Feature\Desktop;

use App\Actions\Desktop\BuildDesktopSnapshotAction;
use App\Enums\Confidence;
use App\Enums\FormulaStatus;
use App\Exceptions\Domain\DesktopExportException;
use App\Models\ExchangeRate;
use App\Models\Formula;
use App\Models\FormulaLine;
use App\Models\FormulaVersion;
use App\Models\Price;
use App\Models\Source;
use App\Models\Tenant;
use App\Models\TradeMaterial;
use App\Services\Costing\CostReportEngineService;
use App\Support\DecimalNormalizer;
use App\Support\Desktop\MirrorSchema;
use App\Support\Desktop\RecordVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * S-09 / D-08, server side of the offline pull: the snapshot of one tenant, its version tokens, tenant isolation, plaintext lines,
 * the command, and the cross-language proof that the desktop's SQLite + engine reproduces the SERVER's cost report byte for byte.
 */
class DesktopExportTest extends TestCase
{
    use RefreshDatabase;

    /** The export is a server-side task (artisan / the desktop build), not an account's request: nothing is signed in. */
    protected bool $signedInAsOwner = false;

    private Tenant $tenant;

    private FormulaVersion $version;

    private TradeMaterial $materialA;

    private TradeMaterial $materialB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['name' => 'Tenant One']);
        $formula = Formula::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'F-100', 'name' => 'Hand case']);

        $source = Source::factory()->create(['title' => 'Quote book', 'kind' => 'supplier_tds']);
        $fxSource = Source::factory()->create(['title' => 'Rate table', 'kind' => 'rate']);
        $this->materialA = TradeMaterial::factory()->active()->create(['trade_name' => 'Material A']);
        $this->materialB = TradeMaterial::factory()->active()->create(['trade_name' => 'Material B']);
        // 60 % x 10 EGP + 40 % x (1.5 USD x 40) = 6 + 24 = 30 EGP/kg
        Price::factory()->create(['trade_material_id' => $this->materialA->id, 'amount' => '10', 'currency' => 'EGP', 'source_id' => $source->id, 'confidence' => Confidence::L2SupplierTds, 'quoted_on' => '2026-11-01']);
        Price::factory()->create(['trade_material_id' => $this->materialB->id, 'amount' => '1.5', 'currency' => 'USD', 'source_id' => $source->id, 'confidence' => Confidence::L2SupplierTds, 'quoted_on' => '2026-11-02']);
        ExchangeRate::factory()->create(['from_currency' => 'USD', 'rate' => '40', 'rate_date' => '2026-11-01', 'source_id' => $fxSource->id]);

        $this->version = FormulaVersion::factory()->create(['formula_id' => $formula->id, 'version' => 1]);
        FormulaLine::factory()->create(['formula_version_id' => $this->version->id, 'line_no' => 1, 'trade_material_id' => $this->materialA->id, 'percent_ww' => '60']);
        FormulaLine::factory()->create(['formula_version_id' => $this->version->id, 'line_no' => 2, 'trade_material_id' => $this->materialB->id, 'percent_ww' => '40']);
        $this->version->update(['status' => FormulaStatus::Approved]);
    }

    /** @return array<string, mixed> */
    private function snapshot(?string $tenantId = null): array
    {
        return app(BuildDesktopSnapshotAction::class)($tenantId ?? $this->tenant->id, MirrorSchema::load());
    }

    public function test_the_snapshot_holds_exactly_the_tenants_mirrored_rows(): void
    {
        $other = Formula::factory()->create(['code' => 'F-OTHER']);
        FormulaVersion::factory()->create(['formula_id' => $other->id]);

        $snapshot = $this->snapshot();

        $this->assertSame('fl-desktop-snapshot', $snapshot['format']);
        $this->assertSame(1, $snapshot['schema_version']);
        $this->assertSame(['tenants', 'sources', 'trade_materials', 'prices', 'exchange_rates', 'formulas', 'formula_versions', 'formula_lines'], array_keys($snapshot['tables']));
        $this->assertCount(1, $snapshot['tables']['tenants']);
        $this->assertSame(['F-100'], array_map(fn (array $e): string => $e['row']['code'], $snapshot['tables']['formulas']));
        $this->assertCount(1, $snapshot['tables']['formula_versions']);
        $this->assertCount(2, $snapshot['tables']['formula_lines']);
        $this->assertCount(2, $snapshot['tables']['prices']);
        $this->assertCount(1, $snapshot['tables']['exchange_rates']);
        $this->assertSame('EGP', $snapshot['meta']['base_currency']);
        $this->assertContains('USD', $snapshot['meta']['supported_currencies']);
        $this->assertSame(config('formula.unpublished_dataset_version'), $snapshot['meta']['dataset_version']);
    }

    public function test_only_mirrored_columns_leave_the_server(): void
    {
        $snapshot = $this->snapshot();
        $schema = MirrorSchema::load();

        foreach ($schema->tableNames() as $table) {
            foreach ($snapshot['tables'][$table] as $entry) {
                $this->assertSame($schema->columnNames($table), array_keys($entry['row']), $table);
            }
        }
        $this->assertArrayNotHasKey('wrapped_data_key', $snapshot['tables']['tenants'][0]['row']);
    }

    public function test_every_row_carries_its_version_token_and_the_snapshot_id_covers_them_all(): void
    {
        $snapshot = $this->snapshot();

        foreach ($snapshot['tables'] as $rows) {
            foreach ($rows as $entry) {
                $this->assertSame(RecordVersion::of($entry['row']), $entry['version']);
            }
        }
        $this->assertSame(RecordVersion::snapshotId($snapshot['tables']), $snapshot['snapshot_id']);
        $this->assertSame($snapshot, $this->snapshot(), 'the same data gives the same snapshot');
    }

    public function test_formula_lines_leave_as_plaintext_even_though_they_are_encrypted_at_rest(): void
    {
        $stored = DB::table('formula_lines')->where('formula_version_id', $this->version->id)->orderBy('line_no')->value('percent_ww');
        $this->assertStringStartsWith('enc:v1:', $stored);

        $lines = array_map(fn (array $e): array => $e['row'], $this->snapshot()['tables']['formula_lines']);
        usort($lines, fn (array $a, array $b): int => $a['line_no'] <=> $b['line_no']);

        $this->assertSame(['60', '40'], array_column($lines, 'percent_ww'));
        $this->assertSame([$this->materialA->id, $this->materialB->id], array_column($lines, 'trade_material_id'));
        $this->assertSame([1, 2], array_column($lines, 'line_no'));
        $this->assertSame([false, false], array_column($lines, 'is_qs'));
    }

    public function test_an_unknown_tenant_is_refused(): void
    {
        $this->assertThrowsException(DesktopExportException::class, fn () => $this->snapshot('00000000-0000-4000-8000-00000000dead'));
    }

    public function test_the_command_writes_a_private_file_and_never_overwrites(): void
    {
        $path = sys_get_temp_dir().'/fl-desktop-'.bin2hex(random_bytes(4)).'.json';

        $this->artisan('desktop:export', ['--tenant' => $this->tenant->id, '--out' => $path])->assertSuccessful();
        $this->assertSame(0600, fileperms($path) & 0777);
        $written = json_decode(file_get_contents($path), true);
        $this->assertSame($this->tenant->id, $written['tenant_id']);

        $this->artisan('desktop:export', ['--tenant' => $this->tenant->id, '--out' => $path])->assertFailed();
        $this->artisan('desktop:export', ['--tenant' => $this->tenant->id])->assertFailed();
        $this->artisan('desktop:export', ['--out' => $path.'.2'])->assertFailed();
        $this->assertFileDoesNotExist($path.'.2');
        unlink($path);
    }

    public function test_golden_vectors_are_shared_with_the_desktop_app(): void
    {
        $vectors = json_decode(file_get_contents(base_path('../desktop/tests/fixtures/record-version.json')), true);

        foreach ($vectors['recordVersion'] as $vector) {
            $this->assertSame(hash('sha256', $vector['canonical']), $vector['sha256']);
            $this->assertSame($vector['sha256'], RecordVersion::of($vector['row']), $vector['table']);
        }
        foreach ($vectors['versionHash'] as $vector) {
            $canonical = array_map(fn (array $line): array => array_filter([
                'lineNo' => (string) $line['line_no'],
                'tradeMaterialId' => $line['trade_material_id'],
                'percentWw' => $line['percent_ww'] === null ? null : DecimalNormalizer::normalize($line['percent_ww']),
                'isQs' => $line['is_qs'],
                'phase' => $line['phase'],
                'additionTempC' => $line['addition_temp_c'] === null ? null : DecimalNormalizer::normalize($line['addition_temp_c']),
            ], fn (mixed $value, string $key): bool => $key !== 'additionTempC' || $value !== null, ARRAY_FILTER_USE_BOTH), $vector['lines']);
            $this->assertSame($vector['sha256'], FormulaVersion::hashLines($canonical));
        }
    }

    public function test_the_desktop_reproduces_the_servers_cost_report_byte_for_byte(): void
    {
        $server = app(CostReportEngineService::class)->run($this->version)['report'];
        $this->assertSame('30', $server['total']['value']);

        $result = Process::path(base_path('../desktop'))
            ->timeout(60)
            ->input(json_encode(['snapshot' => $this->snapshot(), 'versionId' => $this->version->id], JSON_THROW_ON_ERROR))
            ->run([config('engine.node_binary'), '--experimental-transform-types', '--no-warnings', '--import', '../../packages/engine/scripts/node-ts/register.mjs', 'scripts/cost-from-snapshot.ts']);
        $this->assertTrue($result->successful(), $result->errorOutput());
        $desktop = json_decode($result->output(), true);

        $this->assertSame($server['total']['value'], $desktop['total']['value']);
        $this->assertSame($server['inputHash'], $desktop['inputHash'], 'the desktop fed the engine the same input');
        $this->assertSame($server['outputHash'], $desktop['outputHash'], 'and got the same output');
    }
}
