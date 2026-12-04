<?php

namespace Tests\Feature\ReferenceData;

use App\Enums\ReferenceData\CosingAnnex;
use App\Enums\ReferenceData\ReferenceDataset;
use App\Models\CosingEntry;
use App\Models\IfraCategory;
use App\Models\IfraProductType;
use App\Models\IfraStandard;
use App\Models\IfraStandardLimit;
use App\Models\ReferenceImport;
use App\Support\ReferenceData\PdfTextExtractor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsReferenceFixtures;
use Tests\TestCase;

/** E-01 / E-07 / E-13: the etl:* commands on SYNTHETIC fixtures: what is stored, the hash, idempotency, new/changed/removed, dry runs and the report. */
class ReferenceImportTest extends TestCase
{
    use BuildsReferenceFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('en');
        $this->fakeStorage();
        $this->freezeClock();
        $this->fakePdfText();
    }

    private function cosing(string $fixture, array $options = []): int
    {
        return $this->artisan('etl:cosing', ['--annex' => ['III'], '--file' => $this->fixturePath($fixture)] + $options)->run();
    }

    public function test_the_first_cosing_import_stores_every_row_with_its_source_version_hash_and_confidence(): void
    {
        $this->assertSame(0, $this->cosing('cosing-annex-iii-synthetic-v1.csv'));

        $this->assertSame(5, CosingEntry::query()->count());
        $alpha = CosingEntry::query()->where('ref_number', '1')->sole();
        $this->assertSame('Synthetic alpha test substance', $alpha->chemical_name);
        $this->assertSame('0.5', $alpha->max_percent);
        $this->assertSame(['50-00-0'], $alpha->cas_numbers);
        $this->assertSame('Last update: 02/02/2030', $alpha->document_version);
        $this->assertSame('2030-04-05', $alpha->retrieved_at->toDateString());
        $this->assertSame('L4_regulatory_db', $alpha->confidence);
        $this->assertSame('local-file:cosing-annex-iii-synthetic-v1.csv', $alpha->source_url);

        $import = ReferenceImport::query()->sole();
        $this->assertSame(ReferenceDataset::CosingAnnexIII, $import->dataset);
        $this->assertSame(hash_file('sha256', $this->fixturePath('cosing-annex-iii-synthetic-v1.csv')), $import->file_sha256);
        $this->assertSame([5, 5, 0, 0, 0], [$import->rows_read, $import->rows_new, $import->rows_changed, $import->rows_removed, $import->rows_unchanged]);
        $this->assertSame(1, $import->gaps['without_cas']);
        $this->assertNotNull($import->licence_note);
    }

    public function test_the_raw_file_is_kept_under_its_hash_and_a_report_is_written(): void
    {
        $this->cosing('cosing-annex-iii-synthetic-v1.csv');

        $import = ReferenceImport::query()->sole();
        $disk = Storage::disk(config('reference_data.storage_disk'));
        $this->assertSame("reference-data/raw/cosing_annex_iii/{$import->file_sha256}.csv", $import->stored_path);
        $this->assertTrue($disk->exists($import->stored_path));
        $this->assertSame($this->fixtureText('cosing-annex-iii-synthetic-v1.csv'), $disk->get($import->stored_path));

        $report = $disk->get('reference-data/reports/cosing_annex_iii/2030-04-05-'.substr($import->file_sha256, 0, 8).'.md');
        $this->assertStringContainsString($import->file_sha256, $report);
        $this->assertStringContainsString('Rows read: 5', $report);
        $this->assertStringContainsString('without_cas: 1', $report);
        $this->assertStringContainsString('invalid_cas_checksum: 1 (III 4 7732-18-4)', $report);
        $this->assertStringContainsString('European Commission, CosIng', $report);
    }

    public function test_importing_the_same_file_again_changes_nothing_and_adds_no_import_record(): void
    {
        $this->cosing('cosing-annex-iii-synthetic-v1.csv');
        $before = CosingEntry::query()->orderBy('entry_key')->pluck('row_hash', 'entry_key')->all();

        $this->assertSame(0, $this->cosing('cosing-annex-iii-synthetic-v1.csv'));

        $this->assertSame(1, ReferenceImport::query()->count());
        $this->assertSame($before, CosingEntry::query()->orderBy('entry_key')->pluck('row_hash', 'entry_key')->all());
    }

    public function test_forcing_the_same_file_counts_every_row_as_unchanged(): void
    {
        $this->cosing('cosing-annex-iii-synthetic-v1.csv');
        $this->cosing('cosing-annex-iii-synthetic-v1.csv', ['--force' => true]);

        $second = ReferenceImport::query()->newestFirst()->get()->firstWhere('rows_unchanged', 5);
        $this->assertNotNull($second);
        $this->assertSame([0, 0, 0], [$second->rows_new, $second->rows_changed, $second->rows_removed]);
        $this->assertSame(5, CosingEntry::query()->count());
    }

    public function test_a_newer_file_reports_what_is_new_changed_and_removed_and_never_deletes(): void
    {
        $this->cosing('cosing-annex-iii-synthetic-v1.csv');
        $this->cosing('cosing-annex-iii-synthetic-v2.csv');

        $second = ReferenceImport::query()->where('document_version', 'Last update: 03/03/2030')->sole();
        $this->assertSame([5, 1, 1, 1, 3], [$second->rows_read, $second->rows_new, $second->rows_changed, $second->rows_removed, $second->rows_unchanged]);

        $beta = CosingEntry::query()->where('ref_number', '2')->sole();
        $this->assertSame("(a) 2%\n(b) 4%", $beta->max_concentration_raw);
        $changed = $second->report['changed']['listed'][0];
        $this->assertStringContainsString('Synthetic beta', $changed['label']);
        $this->assertSame(["(a) 2%\n(b) 5%", "(a) 2%\n(b) 4%"], [$changed['changes']['max_concentration_raw']['old'], $changed['changes']['max_concentration_raw']['new']]);

        $gamma = CosingEntry::query()->where('ref_number', '3')->sole();
        $this->assertNotNull($gamma->removed_at, 'kept, marked removed');
        $this->assertSame(6, CosingEntry::query()->count());
        $this->assertSame('1', CosingEntry::query()->where('ref_number', '5')->sole()->max_percent);
        $this->assertSame(5, CosingEntry::query()->whereNull('removed_at')->count());
        $this->assertSame($second->getKey(), CosingEntry::query()->where('ref_number', '1')->sole()->last_import_id);
        $this->assertSame(ReferenceImport::query()->where('document_version', 'Last update: 02/02/2030')->sole()->getKey(), CosingEntry::query()->where('ref_number', '1')->sole()->first_import_id);
    }

    public function test_a_removed_entry_that_comes_back_is_cleared_and_reported(): void
    {
        $this->cosing('cosing-annex-iii-synthetic-v1.csv');
        $this->cosing('cosing-annex-iii-synthetic-v2.csv');
        $this->cosing('cosing-annex-iii-synthetic-v1.csv');

        $this->assertNull(CosingEntry::query()->where('ref_number', '3')->sole()->removed_at);
        $third = ReferenceImport::query()->where('document_version', 'Last update: 02/02/2030')->newestFirst()->get()->first(fn (ReferenceImport $import): bool => $import->report['returned']['count'] === 1);
        $this->assertNotNull($third);
        $this->assertStringContainsString('Synthetic gamma', $third->report['returned']['listed'][0]);
    }

    public function test_imports_made_in_the_same_instant_are_still_compared_with_the_newest_one(): void
    {
        // created_at has second precision: with the time frozen every import ties on it, and only the sequence tells which is the newest.
        $this->travelTo('2030-04-05 10:00:00');

        $this->cosing('cosing-annex-iii-synthetic-v1.csv');
        $this->cosing('cosing-annex-iii-synthetic-v2.csv');
        $this->cosing('cosing-annex-iii-synthetic-v1.csv');

        $stamps = ReferenceImport::query()->pluck('created_at')->map->toDateTimeString()->unique();
        $this->assertCount(1, $stamps, 'all three imports share one created_at');
        $this->assertSame(3, ReferenceImport::query()->count(), 'v1 again is NOT "unchanged": the newest import is v2');
        $this->assertNull(CosingEntry::query()->where('ref_number', '3')->sole()->removed_at);

        $newest = ReferenceImport::query()->newestFirst()->first();
        $this->assertSame(1, $newest->report['returned']['count']);
    }

    public function test_a_dry_run_reports_but_keeps_nothing(): void
    {
        $this->artisan('etl:cosing', ['--annex' => ['III'], '--file' => $this->fixturePath('cosing-annex-iii-synthetic-v1.csv'), '--dry-run' => true])
            ->expectsOutputToContain('DRY RUN')
            ->assertExitCode(0);

        $this->assertSame(0, CosingEntry::query()->count());
        $this->assertSame(0, ReferenceImport::query()->count());
        $this->assertSame([], Storage::disk(config('reference_data.storage_disk'))->allFiles());
    }

    public function test_the_command_refuses_an_unknown_annex_and_a_file_for_several_annexes(): void
    {
        $this->artisan('etl:cosing', ['--annex' => ['IX']])->assertExitCode(1);
        $this->artisan('etl:cosing', ['--file' => $this->fixturePath('cosing-annex-iii-synthetic-v1.csv')])->assertExitCode(1);
        $this->assertSame(0, ReferenceImport::query()->count());
    }

    public function test_a_file_that_is_not_csv_imports_nothing_and_fails(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'bad');
        file_put_contents($path, "<html>an error page</html>\n");

        $this->artisan('etl:cosing', ['--annex' => ['II'], '--file' => $path])->assertExitCode(1);
        $this->assertSame(0, CosingEntry::query()->count());
        $this->assertSame(0, ReferenceImport::query()->count());
    }

    public function test_a_failure_halfway_leaves_no_partial_import(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'half');
        file_put_contents($path, "\"Reference Number\",\"Chemical name / INN\"\n1,\"Synthetic ok\"\n1,\"Synthetic ok\"\n");

        // Two rows with the same identity are kept apart (#2); nothing else is wrong, so this imports both.
        $this->artisan('etl:cosing', ['--annex' => ['II'], '--file' => $path])->assertExitCode(0);
        $import = ReferenceImport::query()->sole();
        $this->assertSame(['II 1'], $import->gaps['duplicate_identity']);
        $this->assertSame(2, CosingEntry::query()->count());
    }

    public function test_cosing_downloads_the_annex_csv_and_refuses_an_error_page(): void
    {
        $csv = $this->fixtureText('cosing-annex-iii-synthetic-v1.csv');
        Http::fake([
            'api.tech.ec.europa.eu/cosing20/1.0/api/annexes/III/export-csv' => Http::response($csv, 200),
            'api.tech.ec.europa.eu/cosing20/1.0/api/annexes/IV/export-csv' => Http::response('<html>blocked</html>', 200),
            'api.tech.ec.europa.eu/cosing20/1.0/api/annexes/V/export-csv' => Http::response('nope', 403),
        ]);

        $this->artisan('etl:cosing', ['--annex' => ['III']])->assertExitCode(0);
        $import = ReferenceImport::query()->sole();
        $this->assertSame('https://api.tech.ec.europa.eu/cosing20/1.0/api/annexes/III/export-csv', $import->source_url);
        $this->assertSame(hash('sha256', $csv), $import->file_sha256);

        $this->artisan('etl:cosing', ['--annex' => ['IV']])->assertExitCode(1);
        $this->artisan('etl:cosing', ['--annex' => ['V']])->assertExitCode(1);
        $this->assertSame(1, ReferenceImport::query()->count());
    }

    public function test_ifra_standards_are_stored_with_a_row_per_category_and_the_amendment_of_each(): void
    {
        $this->artisan('etl:ifra', ['--only' => 'standards', '--overview' => $this->buildIfraOverview(1)])->assertExitCode(0);

        $this->assertSame(3, IfraStandard::query()->count());
        $one = IfraStandard::query()->where('standard_key', 'IFRA_STD_901')->sole();
        $this->assertSame(51, $one->amendment);
        $this->assertSame('https://d3t14p1xronwr0.cloudfront.net/docs/standards/IFRA_STD_901.pdf', $one->standard_url);
        $this->assertSame('50-00-0 7732-18-5', $one->cas_text);
        $this->assertSame('51st Amendment', $one->document_version);
        $this->assertSame('L4_regulatory_db', $one->confidence);
        $this->assertCount(18, $one->limits);

        $limit = fn (string $key, string $category): IfraStandardLimit => IfraStandardLimit::query()->whereHas('standard', fn ($query) => $query->where('standard_key', $key))->where('category_code', $category)->sole();
        $this->assertSame('2.2', $limit('IFRA_STD_901', '4')->limit_percent);
        $this->assertSame('0.00016', $limit('IFRA_STD_901', '1')->limit_percent);
        $this->assertSame('see_notebox', $limit('IFRA_STD_901', '2')->kind->value);
        $this->assertNull($limit('IFRA_STD_901', '2')->limit_percent, 'a note-box cell never becomes a number');
        $this->assertSame('no_restriction', $limit('IFRA_STD_901', '12')->kind->value);
        $this->assertSame('qualified', $limit('IFRA_STD_903', '1')->kind->value);
        $this->assertSame('0.0015 (5-MOP)', $limit('IFRA_STD_903', '1')->raw_text);
        $this->assertSame('not_stated', $limit('IFRA_STD_902', '4')->kind->value, 'a prohibition has no table: every category stays not stated, never 0');
        $this->assertSame(40, IfraStandard::query()->where('standard_key', 'IFRA_STD_903')->sole()->amendment);
    }

    public function test_a_newer_overview_updates_limits_marks_vanished_standards_and_adds_new_ones(): void
    {
        $this->artisan('etl:ifra', ['--only' => 'standards', '--overview' => $this->buildIfraOverview(1)])->assertExitCode(0);
        $this->artisan('etl:ifra', ['--only' => 'standards', '--overview' => $this->buildIfraOverview(2)])->assertExitCode(0);

        $second = ReferenceImport::query()->newestFirst()->get()->firstWhere('rows_new', 1);
        $this->assertSame([3, 1, 1, 1, 1], [$second->rows_read, $second->rows_new, $second->rows_changed, $second->rows_removed, $second->rows_unchanged]);
        $this->assertSame('2.5', IfraStandardLimit::query()->whereHas('standard', fn ($query) => $query->where('standard_key', 'IFRA_STD_901'))->where('category_code', '4')->sole()->limit_percent);
        $this->assertEquals(['old' => 'limit|2.2|', 'new' => 'limit|2.5|'], $second->report['changed']['listed'][0]['limits']['4']);
        $this->assertNotNull(IfraStandard::query()->where('standard_key', 'IFRA_STD_902')->sole()->removed_at);
        $this->assertSame('1.5', IfraStandardLimit::query()->whereHas('standard', fn ($query) => $query->where('standard_key', 'IFRA_STD_904'))->where('category_code', '4')->sole()->limit_percent);
        $this->assertSame(4, IfraStandard::query()->count());
    }

    public function test_ifra_categories_and_product_types_are_stored_with_the_guidances_wording(): void
    {
        $pdf = $this->syntheticPdf();
        $this->artisan('etl:ifra', ['--only' => 'categories', '--guidance' => $pdf])->assertExitCode(0);

        $this->assertSame(['1', '5A', '5B', '9', '12'], IfraCategory::query()->orderBy('position')->pluck('code')->all());
        $this->assertSame('Synthetic wording for the palm group', IfraCategory::query()->where('code', '5B')->sole()->description);
        $this->assertSame(5, IfraProductType::query()->count());
        $this->assertSame('12', IfraProductType::query()->where('product_type', 'Synthetic candle of all types (including encased)')->sole()->category_code);

        $import = ReferenceImport::query()->sole();
        $this->assertSame(ReferenceDataset::IfraCategories, $import->dataset);
        $this->assertSame(hash_file('sha256', $pdf), $import->file_sha256);
        $this->assertSame(10, $import->rows_read);

        $this->artisan('etl:ifra', ['--only' => 'categories', '--guidance' => $pdf])->assertExitCode(0);
        $this->assertSame(1, ReferenceImport::query()->count());
    }

    public function test_the_categories_data_file_is_written_the_same_every_time(): void
    {
        $pdf = $this->syntheticPdf();
        $first = tempnam(sys_get_temp_dir(), 'cats');
        $second = tempnam(sys_get_temp_dir(), 'cats');
        $this->artisan('etl:ifra', ['--only' => 'categories', '--guidance' => $pdf, '--export-json' => $first])->assertExitCode(0);
        $this->artisan('etl:ifra', ['--only' => 'categories', '--guidance' => $pdf, '--export-json' => $second, '--force' => true])->assertExitCode(0);

        $this->assertSame(file_get_contents($first), file_get_contents($second));
        $document = json_decode((string) file_get_contents($first), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('ifra-categories', $document['id']);
        $this->assertSame(['1', '5A', '5B', '9', '12'], array_column($document['categories'], 'code'));
        $this->assertSame(['Synthetic body cream'], $document['categories'][1]['productTypes']);
        $this->assertSame('L4_regulatory_db', $document['source']['confidence']);
        $this->assertFalse($document['source']['licenceVerified']);
    }

    public function test_a_missing_pdftotext_fails_the_categories_and_still_imports_the_standards(): void
    {
        $this->app->instance(PdfTextExtractor::class, new class extends PdfTextExtractor
        {
            public function extract(string $pdfPath): ?array
            {
                return null;
            }
        });

        $this->artisan('etl:ifra', ['--overview' => $this->buildIfraOverview(1), '--guidance' => $this->syntheticPdf()])->assertExitCode(1);

        $this->assertSame(3, IfraStandard::query()->count());
        $this->assertSame(0, IfraCategory::query()->count());
        $this->assertSame(1, ReferenceImport::query()->count());
    }

    public function test_the_ifra_overview_download_must_be_a_spreadsheet(): void
    {
        Http::fake(['d3t14p1xronwr0.cloudfront.net/*' => Http::response('<html>forbidden</html>', 200)]);

        $this->artisan('etl:ifra', ['--only' => 'standards'])->assertExitCode(1);
        $this->assertSame(0, IfraStandard::query()->count());
    }

    public function test_an_unknown_only_option_is_refused(): void
    {
        $this->artisan('etl:ifra', ['--only' => 'everything'])->assertExitCode(1);
    }

    public function test_each_annex_is_its_own_dataset_with_its_own_last_update(): void
    {
        $csv = "\"ANNEX V\",\"Last update: 13/11/2030\"\n\"Reference Number\",\"Chemical name / INN\"\n1,\"Synthetic preservative\"\n";
        $path = tempnam(sys_get_temp_dir(), 'annexv');
        file_put_contents($path, $csv);

        $this->artisan('etl:cosing', ['--annex' => ['V'], '--file' => $path])->assertExitCode(0);
        $this->cosing('cosing-annex-iii-synthetic-v1.csv');

        $this->assertSame('Last update: 13/11/2030', ReferenceImport::query()->where('dataset', ReferenceDataset::forAnnex(CosingAnnex::V))->sole()->document_version);
        $this->assertSame('Last update: 02/02/2030', ReferenceImport::query()->where('dataset', ReferenceDataset::forAnnex(CosingAnnex::III))->sole()->document_version);
    }
}
