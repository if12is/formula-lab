<?php

namespace Tests\Feature\UsageRanges;

use App\Models\UsageRange;
use App\Models\UsageRangeImport;
use App\Support\UsageRanges\CpdatCompositionReader;
use App\Support\UsageRanges\CpdatReadCounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use ZipArchive;

class EtlCpdatTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = ['Data Document ID', 'Data Source', 'PUC General Category', 'PUC Product Family', 'PUC Product Type', 'DTXSID', 'Raw Chemical Name', 'Curated Chemical Name', 'Curated CAS', 'Unit Type', 'Lower Weight Fraction', 'Upper Weight Fraction', 'Central Weight Fraction', 'Weight Fraction Type'];

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake((string) config('reference_data.storage_disk'));
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    /** @param  list<list<string>>  $rows */
    private function zip(array $rows): string
    {
        $csv = fopen('php://temp', 'r+');
        fputcsv($csv, self::HEADER, ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($csv, $row, ',', '"', '');
        }
        rewind($csv);
        $path = tempnam(sys_get_temp_dir(), 'cpdat-test');
        $this->files[] = $path;
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString((string) config('usage_ranges.source.csv_name'), (string) stream_get_contents($csv));
        $zip->close();

        return $path;
    }

    /** @return list<string> */
    private function row(string $doc, string $general, string $type, string $unit, string $low, string $high, string $central, string $kind = 'reported', string $dtxsid = 'DTXSID1', string $cas = '7647-14-5'): array
    {
        return [$doc, 'src', $general, 'family x', $type, $dtxsid, 'Salt', 'Sodium chloride', $cas, $unit, $low, $high, $central, $kind];
    }

    /** @return list<list<string>> */
    private function rows(): array
    {
        return [
            $this->row('1', 'Personal care', 'shampoo', 'percent', '', '', '0.01'),
            $this->row('2', 'Personal care', 'shampoo', 'percent', '', '', '0.02'),
            $this->row('3', 'Personal care', 'shampoo', 'percent', '0.02', '0.06', ''),
            $this->row('4', 'Personal care', 'shampoo', 'percent', '', '', '0.03', 'predicted'),
            $this->row('5', 'Food', 'shampoo', 'percent', '', '', '0.03'),
            $this->row('6', 'Personal care', 'shampoo', 'ppm', '', '', '0.03'),
            $this->row('7', 'Personal care', 'shampoo', 'percent', '0.01', '', ''),
            $this->row('8', 'Personal care', 'shampoo', 'percent', '0', '1', ''),
            $this->row('9', 'Personal care', 'shampoo', 'percent', '', '', '', 'reported'),
        ];
    }

    public function test_reader_keeps_only_reported_in_scope_usable_records_and_counts_each_exclusion(): void
    {
        $counts = new CpdatReadCounts;
        $records = iterator_to_array((new CpdatCompositionReader)->read($this->zip($this->rows()), $counts), false);

        $this->assertCount(3, $records);
        $this->assertSame(9, $counts->read);
        $this->assertSame(8, $counts->inScope);
        $this->assertSame(3, $counts->used);
        $this->assertSame(['not_reported' => 1, 'other_unit' => 1, 'one_sided' => 1, 'whole_range' => 1, 'no_amount' => 1], $counts->excluded);
    }

    public function test_import_stores_hand_computed_min_median_max_and_is_idempotent(): void
    {
        $path = $this->zip($this->rows());
        $this->artisan('etl:cpdat', ['--file' => $path])->assertSuccessful();

        // points 1, 2 and (2+6)/2 = 4 percent; lows 1, 2, 2; highs 1, 2, 6 -> min 1, median 2, max 6
        $type = UsageRange::query()->where('level', 'type')->firstOrFail();
        $this->assertSame([3, '1', '2', '6', 'reported'], [$type->n_records, $type->min_percent, $type->median_percent, $type->max_percent, $type->record_kind]);
        $this->assertSame(2, UsageRange::query()->count());
        $this->assertSame(2, UsageRangeImport::query()->firstOrFail()->groups_new);

        $this->artisan('etl:cpdat', ['--file' => $path])->assertSuccessful();
        $this->assertSame(1, UsageRangeImport::query()->count());
        $this->assertSame(2, UsageRange::query()->count());
    }

    public function test_a_changed_file_updates_changed_groups_and_marks_vanished_ones_removed_not_deleted(): void
    {
        $this->artisan('etl:cpdat', ['--file' => $this->zip($this->rows())])->assertSuccessful();

        $next = [$this->row('1', 'Personal care', 'shampoo', 'percent', '', '', '0.05'), $this->row('2', 'Personal care', 'shampoo', 'percent', '', '', '0.07', dtxsid: 'DTXSID2', cas: '56-81-5')];
        $this->artisan('etl:cpdat', ['--file' => $this->zip($next)])->assertSuccessful();

        $changed = UsageRange::query()->where('level', 'type')->where('dtxsid', 'DTXSID1')->firstOrFail();
        $this->assertSame(['5', '5', '5', 1], [$changed->min_percent, $changed->median_percent, $changed->max_percent, $changed->n_records]);
        $this->assertSame(4, UsageRange::query()->count());
        $this->assertSame(0, UsageRange::query()->whereNotNull('removed_at')->count());

        $this->artisan('etl:cpdat', ['--file' => $this->zip([$next[1]]), '--force' => true])->assertSuccessful();
        $this->assertSame(2, UsageRange::query()->whereNotNull('removed_at')->count());
        $this->assertSame(4, UsageRange::query()->count());
    }

    public function test_dry_run_keeps_nothing(): void
    {
        $this->artisan('etl:cpdat', ['--file' => $this->zip($this->rows()), '--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, UsageRange::query()->count());
        $this->assertSame(0, UsageRangeImport::query()->count());
    }

    public function test_a_file_that_is_not_a_zip_or_has_no_usable_record_fails_with_a_translated_message(): void
    {
        $bad = tempnam(sys_get_temp_dir(), 'cpdat-bad');
        $this->files[] = $bad;
        file_put_contents($bad, 'not a zip');
        $this->artisan('etl:cpdat', ['--file' => $bad])->assertFailed();

        $this->artisan('etl:cpdat', ['--file' => $this->zip([$this->row('1', 'Food', 'x', 'percent', '', '', '0.1')])])->assertFailed();
        $this->assertSame(0, UsageRange::query()->count());
    }

    public function test_the_usage_ranges_page_filters_and_empty_state(): void
    {
        $this->get(route('starting-points.usage-ranges'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('StartingPoints/UsageRanges')->where('list.rows', [])->where('sources', []));

        $this->artisan('etl:cpdat', ['--file' => $this->zip($this->rows())])->assertSuccessful();

        $this->get(route('starting-points.usage-ranges', ['level' => 'type']))->assertInertia(fn (Assert $page) => $page
            ->has('list.rows', 1)->where('list.rows.0.median', '2')->where('sources.0.dataset', 'cpdat'));
        $this->get(route('starting-points.usage-ranges', ['search' => 'nothing-like-this']))->assertInertia(fn (Assert $page) => $page->has('list.rows', 0));
    }
}
