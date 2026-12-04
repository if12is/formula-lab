<?php

namespace Tests\Feature\ReferenceData;

use App\Enums\ReferenceData\CosingAnnex;
use App\Enums\ReferenceData\ReferenceDataset;
use App\Enums\ReferenceData\ReviewStatus;
use App\Models\CodexOilValue;
use App\Models\CosingEntry;
use App\Models\DidEntry;
use App\Models\ReferenceImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsReferenceFixtures;
use Tests\TestCase;

/** E-02 / E-05: the hand-extracted datasets (Codex CXS 210/211, DID list) from SYNTHETIC extraction templates: what is stored, null for the unreadable, review flag, idempotency, report. */
class ManualDatasetImportTest extends TestCase
{
    use BuildsReferenceFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('en');
        $this->fakeStorage();
        $this->freezeClock();
        Http::fake();
    }

    private function codex(string $fixture, array $options = []): int
    {
        return $this->artisan('etl:codex', ['--file' => $this->fixturePath($fixture)] + $options)->run();
    }

    private function did(string $fixture, array $options = []): int
    {
        return $this->artisan('etl:did', ['--file' => $this->fixturePath($fixture)] + $options)->run();
    }

    public function test_the_template_commands_write_the_blank_header_and_nothing_else(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'tpl');

        $this->assertSame(0, $this->artisan('etl:codex', ['--template' => $path])->run());
        $this->assertStringStartsWith('standard,oil_key,oil_name,property,min,max,unit', (string) file_get_contents($path));
        $this->assertSame(1, substr_count((string) file_get_contents($path), "\n"));

        $this->assertSame(0, $this->artisan('etl:did', ['--template' => $path])->run());
        $this->assertStringStartsWith('did_number,name,cas,ec,parameter,label,value,unit,source_url,source_page', (string) file_get_contents($path));
        $this->assertSame(0, CodexOilValue::query()->count() + DidEntry::query()->count());
    }

    public function test_codex_rows_keep_their_source_page_version_confidence_and_review_flag(): void
    {
        $this->assertSame(0, $this->codex('codex-oils-synthetic-v1.csv'));

        $this->assertSame(4, CodexOilValue::query()->count());
        $sap = CodexOilValue::query()->where('property', 'sap')->sole();
        $this->assertSame(['100', '110'], [$sap->min_value, $sap->max_value]);
        $this->assertSame('https://example.test/synthetic-codex', $sap->source_url);
        $this->assertSame('p. 7', $sap->source_page);
        $this->assertSame('SYNTHETIC v1', $sap->document_version);
        $this->assertSame('2030-04-05', $sap->retrieved_at->toDateString());
        $this->assertSame('L3_standard', $sap->confidence);
        $this->assertSame(ReviewStatus::NeedsReview, $sap->review_status);

        $density = CodexOilValue::query()->where('property', 'density')->sole();
        $this->assertSame(['0.9', '0.95'], [$density->min_value, $density->max_value], 'a decimal comma is read as a decimal point');
        $this->assertSame(ReviewStatus::Reviewed, $density->review_status);
        $this->assertSame('Reviewer Z', $density->reviewed_by);
        $this->assertSame('2030-04-06', $density->reviewed_on->toDateString());
    }

    public function test_an_unreadable_cell_is_null_with_its_text_kept_and_never_zero(): void
    {
        $this->codex('codex-oils-synthetic-v1.csv');

        $acid = CodexOilValue::query()->where('property', 'fa:C12:0')->sole();
        $this->assertNull($acid->min_value);
        $this->assertNull($acid->max_value);
        $this->assertSame('max: ND', $acid->raw_text);

        $import = ReferenceImport::query()->sole();
        $this->assertSame(ReferenceDataset::CodexOils, $import->dataset);
        $this->assertSame(['cxs_210 synthetic-oil-a fa:C12:0'], $import->gaps['no_range']);
        $this->assertCount(1, $import->gaps['unreadable_value']);
        $this->assertSame(3, $import->gaps['needs_review']);
    }

    public function test_the_second_import_reports_new_changed_removed_and_flags_a_changed_value(): void
    {
        $this->codex('codex-oils-synthetic-v1.csv');
        $this->assertSame(0, $this->codex('codex-oils-synthetic-v1.csv'));
        $this->assertSame(1, ReferenceImport::query()->count(), 'a byte-identical file changes nothing');

        $this->assertSame(0, $this->codex('codex-oils-synthetic-v2.csv'));

        $import = ReferenceImport::query()->latest('created_at')->latest('id')->first();
        $this->assertSame([4, 1, 1, 1, 2], [$import->rows_read, $import->rows_new, $import->rows_changed, $import->rows_removed, $import->rows_unchanged]);
        $this->assertNotNull(CodexOilValue::query()->where('property', 'fa:C12:0')->sole()->removed_at, 'a vanished row is marked, never deleted');
        $this->assertSame('105', CodexOilValue::query()->where('property', 'sap')->where('oil_key', 'synthetic-oil-a')->sole()->min_value);

        $kinds = array_column($import->quality['conflicts']['listed'], 'kind');
        $this->assertContains('value_changed', $kinds);
        $this->assertStringContainsString('min_value: 100 -> 105', json_encode($import->quality['conflicts']['listed']));
    }

    public function test_a_file_with_an_impossible_range_or_a_missing_source_stores_nothing(): void
    {
        $this->assertSame(1, $this->codex('codex-oils-synthetic-invalid.csv'));

        $this->assertSame(0, CodexOilValue::query()->count());
        $this->assertSame(0, ReferenceImport::query()->count());
    }

    public function test_without_a_file_the_import_says_the_source_is_typed_in_and_stores_nothing(): void
    {
        $this->artisan('etl:codex')->expectsOutputToContain('typed in from the source')->assertExitCode(1);

        $this->assertSame(0, CodexOilValue::query()->count());
        Http::assertNothingSent();
    }

    public function test_a_dry_run_keeps_nothing(): void
    {
        $this->assertSame(0, $this->codex('codex-oils-synthetic-v1.csv', ['--dry-run' => true]));

        $this->assertSame(0, CodexOilValue::query()->count());
        $this->assertSame(0, ReferenceImport::query()->count());
    }

    public function test_did_entries_keep_parameters_with_unit_page_and_the_text_as_written(): void
    {
        $this->assertSame(0, $this->did('did-synthetic-v1.csv'));

        $this->assertSame(2, DidEntry::query()->count());
        $one = DidEntry::query()->where('did_number', 'SYN-1')->sole();
        $this->assertSame(['50-00-0'], $one->cas_numbers);
        $this->assertSame('12.5', $one->parameters['param_one']['value']);
        $this->assertSame('synthetic unit', $one->parameters['param_one']['unit']);
        $this->assertSame('p. 1', $one->parameters['param_one']['page']);
        $this->assertNull($one->parameters['param_two']['value']);
        $this->assertSame('<1', $one->parameters['param_two']['raw']);
        $this->assertSame('L4_regulatory_db', $one->confidence);
        $this->assertSame(ReviewStatus::NeedsReview, $one->review_status);
        $this->assertSame(ReviewStatus::Reviewed, DidEntry::query()->where('did_number', 'SYN-2')->sole()->review_status);

        $import = ReferenceImport::query()->sole();
        $this->assertSame(['SYN-2'], $import->gaps['without_cas']);
        $this->assertCount(1, $import->gaps['unreadable_value']);
    }

    public function test_a_second_did_file_marks_the_missing_entry_removed_and_reports_the_changed_one(): void
    {
        $this->did('did-synthetic-v1.csv');
        $this->did('did-synthetic-v2.csv');

        $import = ReferenceImport::query()->latest('created_at')->latest('id')->first();
        $this->assertSame([1, 0, 1, 1], [$import->rows_read, $import->rows_new, $import->rows_changed, $import->rows_removed]);
        $this->assertNotNull(DidEntry::query()->where('did_number', 'SYN-2')->sole()->removed_at);
        $this->assertSame('13', DidEntry::query()->where('did_number', 'SYN-1')->sole()->parameters['param_one']['value']);
    }

    public function test_did_rows_that_repeat_a_parameter_or_rename_a_number_are_rejected(): void
    {
        $this->assertSame(1, $this->did('did-synthetic-invalid.csv'));

        $this->assertSame(0, DidEntry::query()->count());
    }

    public function test_the_quality_report_flags_a_did_substance_that_cosing_annex_ii_prohibits(): void
    {
        CosingEntry::factory()->create(['annex' => CosingAnnex::II, 'ref_number' => '99', 'cas_numbers' => ['50-00-0']]);

        $this->did('did-synthetic-v1.csv');

        $quality = ReferenceImport::query()->where('dataset', ReferenceDataset::DidList)->sole()->quality;
        $this->assertSame(1, $quality['conflicts']['count']);
        $this->assertSame('did_on_prohibited', $quality['conflicts']['listed'][0]['kind']);
        $this->assertTrue($quality['needs_attention']);
        $nulls = collect($quality['nulls'])->keyBy('field');
        $this->assertSame([1, 2], [$nulls['cas_raw']['null'], $nulls['cas_raw']['total']]);
        $this->assertSame([1, 3], [$nulls['parameter_value']['null'], $nulls['parameter_value']['total']]);
    }
}
