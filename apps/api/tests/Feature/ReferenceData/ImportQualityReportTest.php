<?php

namespace Tests\Feature\ReferenceData;

use App\Enums\ReferenceData\CosingAnnex;
use App\Models\CosingEntry;
use App\Models\ReferenceImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsReferenceFixtures;
use Tests\TestCase;

/** E-11: the data-quality report stored with every import (SYNTHETIC rows): counts, empty fields, conflicts with stored data, the Markdown copy. */
class ImportQualityReportTest extends TestCase
{
    use BuildsReferenceFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('en');
        $this->fakeStorage();
        $this->freezeClock();
    }

    private function cosing(string $fixture, array $options = []): int
    {
        return $this->artisan('etl:cosing', ['--annex' => ['III'], '--file' => $this->fixturePath($fixture)] + $options)->run();
    }

    public function test_every_import_stores_a_quality_report_with_counts_and_empty_field_counts(): void
    {
        $this->cosing('cosing-annex-iii-synthetic-v1.csv');

        $quality = ReferenceImport::query()->sole()->quality;
        $this->assertEquals(['read' => 5, 'new' => 5, 'changed' => 0, 'removed' => 0, 'unchanged' => 0], $quality['counts']);
        $this->assertNull($quality['previous']);
        $this->assertSame(5, $quality['current_rows']);
        $cas = collect($quality['nulls'])->firstWhere('field', 'cas_numbers');
        $this->assertSame([1, 5], [$cas['null'], $cas['total']], 'the one entry without a CAS number is counted, not filled');
        $this->assertSame('2030-04-05', $quality['generated_on']);
    }

    public function test_the_second_import_compares_with_the_previous_one(): void
    {
        $this->cosing('cosing-annex-iii-synthetic-v1.csv');
        $this->cosing('cosing-annex-iii-synthetic-v2.csv');

        $latest = ReferenceImport::query()->latest('created_at')->latest('id')->first();
        $this->assertSame($latest->rows_read - 5, $latest->quality['previous']['delta_rows_read']);
        $this->assertSame($latest->rows_removed, $latest->quality['counts']['removed']);
        $this->assertTrue($latest->quality['needs_attention'] || $latest->rows_removed === 0);
    }

    public function test_a_substance_prohibited_in_annex_ii_and_listed_in_annex_iii_is_a_conflict_to_review(): void
    {
        CosingEntry::factory()->create(['annex' => CosingAnnex::II, 'ref_number' => '77', 'cas_numbers' => ['50-00-0']]);

        $this->cosing('cosing-annex-iii-synthetic-v1.csv');

        $quality = ReferenceImport::query()->where('file_name', 'cosing-annex-iii-synthetic-v1.csv')->sole()->quality;
        $this->assertSame(1, $quality['conflicts']['count']);
        $this->assertSame('prohibited_and_listed', $quality['conflicts']['listed'][0]['kind']);
        $this->assertStringContainsString('50-00-0', $quality['conflicts']['listed'][0]['label']);
        $this->assertStringContainsString('CosIng Annex II #77', $quality['conflicts']['listed'][0]['detail']);
        $this->assertTrue($quality['needs_attention']);
    }

    public function test_without_a_conflict_the_list_is_empty_and_the_count_is_zero(): void
    {
        $this->cosing('cosing-annex-iii-synthetic-v1.csv');

        $this->assertSame(['count' => 0, 'listed' => []], ReferenceImport::query()->sole()->quality['conflicts']);
    }

    public function test_the_markdown_report_carries_the_quality_section(): void
    {
        CosingEntry::factory()->create(['annex' => CosingAnnex::II, 'ref_number' => '77', 'cas_numbers' => ['50-00-0']]);
        $this->cosing('cosing-annex-iii-synthetic-v1.csv');

        $import = ReferenceImport::query()->where('file_name', 'cosing-annex-iii-synthetic-v1.csv')->sole();
        $files = Storage::disk(config('reference_data.storage_disk'))->allFiles('reference-data/reports/cosing_annex_iii');
        $this->assertCount(1, $files);
        $markdown = Storage::disk(config('reference_data.storage_disk'))->get($files[0]);
        $this->assertStringContainsString('## Data-quality report', $markdown);
        $this->assertStringContainsString('Field cas_numbers is empty in 1 of 5 current rows', $markdown);
        $this->assertStringContainsString('Conflicts with data already stored: 1', $markdown);
        $this->assertNotNull($import->quality);
    }

    public function test_a_dry_run_leaves_no_quality_report_behind(): void
    {
        $this->cosing('cosing-annex-iii-synthetic-v1.csv', ['--dry-run' => true]);

        $this->assertSame(0, ReferenceImport::query()->count());
    }
}
