<?php

namespace Tests\Feature\ReferenceData;

use App\Enums\ReferenceData\ReferenceDataset;
use App\Models\CosingEntry;
use App\Models\DidEntry;
use App\Models\ObfProduct;
use App\Models\ObfProductIngredient;
use App\Models\ReferenceImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsReferenceFixtures;
use Tests\TestCase;

/** E-09: the Open Beauty Facts importer on SYNTHETIC dump files (never real data): the Egypt filter, ingredient order, nulls, idempotency, report. */
class ObfImportTest extends TestCase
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

    private function obf(string $fixture, array $options = []): int
    {
        return $this->artisan('etl:obf', ['--file' => $this->fixturePath($fixture)] + $options)->run();
    }

    /** @return list<string> */
    private function order(string $code): array
    {
        return ObfProduct::query()->where('code', $code)->sole()->ingredients->pluck('name')->all();
    }

    public function test_only_egypt_products_are_kept_with_their_source_confidence_and_day_read(): void
    {
        $this->assertSame(0, $this->obf('obf-synthetic-v1.jsonl'));

        $this->assertSame(['SYN-0001', 'SYN-0002', 'SYN-0003'], ObfProduct::query()->orderBy('code')->pluck('code')->all(), 'SYN-0004 is sold in France only');
        $one = ObfProduct::query()->where('code', 'SYN-0001')->sole();
        $this->assertSame('SYNTHETIC shampoo one', $one->name);
        $this->assertSame('Synthetic Brand A', $one->brand, 'the first of the listed brands');
        $this->assertSame('Synthetic Brand A, Synthetic Other', $one->brands_raw);
        $this->assertSame('en:synthetic-shampoos', $one->category, 'the last (most specific) category tag');
        $this->assertSame(['en:synthetic-hair', 'en:synthetic-shampoos'], $one->categories);
        $this->assertSame('https://world.openbeautyfacts.org/product/SYN-0001', $one->source_url);
        $this->assertSame('2023-11-14', $one->source_modified_on->toDateString());
        $this->assertSame('2030-04-05', $one->retrieved_at->toDateString());
        $this->assertSame('L6_community', $one->confidence);
    }

    public function test_ingredients_keep_the_pack_order_by_rank_and_fall_back_to_the_tag_list(): void
    {
        $this->obf('obf-synthetic-v1.jsonl');

        $this->assertSame(['Aqua', 'Sodium synthetic sulfate', 'Glycerin'], $this->order('SYN-0001'), 'the dump lists glycerin first but ranks it third');
        $this->assertSame([1, 2, 3], ObfProduct::query()->where('code', 'SYN-0001')->sole()->ingredients->pluck('position')->all());
        $this->assertSame(['en:aqua', 'en:glycerin'], ObfProduct::query()->where('code', 'SYN-0002')->sole()->ingredients->pluck('name')->all());
        $this->assertSame(3, ObfProduct::query()->where('code', 'SYN-0001')->sole()->ingredient_count);
        $this->assertSame('Aqua, Sodium synthetic sulfate, Glycerin', ObfProduct::query()->where('code', 'SYN-0001')->sole()->ingredients_text);
    }

    public function test_a_record_shaped_like_the_real_dump_keeps_the_array_order_without_ranks_and_the_top_level_only(): void
    {
        // The real dump (read 2026-12-08) gives `rank` on only a few entries, percent estimates on all, and nests sub-ingredients; the fixture is SYNTHETIC but has that shape.
        $this->obf('obf-synthetic-real-shape.jsonl');

        $this->assertSame(['Aqua', 'Synthetic oil', 'Parfum'], $this->order('SYN-REAL-1'), 'array order is the pack order; the nested acid and ester are not top-level entries');
        $this->assertSame(3, ObfProduct::query()->where('code', 'SYN-REAL-1')->sole()->ingredient_count);
    }

    public function test_a_field_the_dump_does_not_give_is_null_and_a_product_without_ingredients_is_kept_empty(): void
    {
        $this->obf('obf-synthetic-v1.jsonl');

        $bare = ObfProduct::query()->where('code', 'SYN-0003')->sole();
        $this->assertNull($bare->name);
        $this->assertNull($bare->brand);
        $this->assertNull($bare->category);
        $this->assertNull($bare->ingredients_text);
        $this->assertNull($bare->source_modified_on);
        $this->assertSame([[], 0], [$bare->categories, $bare->ingredient_count]);
        $this->assertSame(0, ObfProductIngredient::query()->where('obf_product_id', $bare->id)->count());
    }

    public function test_the_report_counts_what_was_skipped_and_what_was_missing(): void
    {
        $this->obf('obf-synthetic-v1.jsonl');

        $import = ReferenceImport::query()->sole();
        $this->assertSame(ReferenceDataset::ObfProducts, $import->dataset);
        $this->assertSame([3, 3, 0, 0, 0], [$import->rows_read, $import->rows_new, $import->rows_changed, $import->rows_removed, $import->rows_unchanged]);
        $this->assertSame(7, $import->gaps['lines_read']);
        $this->assertSame(1, $import->gaps['other_countries']);
        $this->assertSame(1, $import->gaps['unreadable_lines']);
        $this->assertSame(['line 5'], $import->gaps['unreadable_samples']);
        $this->assertSame(1, $import->gaps['duplicate_code']);
        $this->assertSame(1, $import->gaps['no_code']);
        $this->assertSame(['SYN-0003'], $import->gaps['no_name']);
        $this->assertSame(['SYN-0003'], $import->gaps['no_ingredients']);
        $this->assertSame(1, $import->gaps['no_brand']);
        $this->assertSame(1, $import->gaps['no_category']);
        $this->assertSame('SYNTHETIC', substr($one = ObfProduct::query()->where('code', 'SYN-0001')->sole()->name, 0, 9), 'the duplicate line did not overwrite the first');
        $this->assertSame('L6_community', ReferenceDataset::ObfProducts->confidence());
    }

    public function test_the_quality_report_lists_the_gaps_and_never_a_conflict(): void
    {
        $this->obf('obf-synthetic-v1.jsonl');

        $quality = ReferenceImport::query()->sole()->quality;
        $nulls = collect($quality['nulls'])->keyBy('field');
        $this->assertSame(3, $quality['current_rows']);
        $this->assertSame([1, 3], [$nulls['name']['null'], $nulls['name']['total']]);
        $this->assertSame(1, $nulls['ingredients']['null']);
        $this->assertSame(0, $quality['conflicts']['count']);
    }

    public function test_the_same_file_again_changes_nothing_and_a_new_file_reports_new_changed_removed(): void
    {
        $this->obf('obf-synthetic-v1.jsonl');
        $this->assertSame(0, $this->obf('obf-synthetic-v1.jsonl'));
        $this->assertSame(1, ReferenceImport::query()->count(), 'a byte-identical file changes nothing');

        $this->assertSame(0, $this->obf('obf-synthetic-v2.jsonl'));

        $import = ReferenceImport::query()->newestFirst()->first();
        $this->assertSame([3, 1, 1, 1, 1], [$import->rows_read, $import->rows_new, $import->rows_changed, $import->rows_removed, $import->rows_unchanged]);
        $this->assertSame(['Glycerin', 'Aqua', 'Sodium synthetic sulfate'], $this->order('SYN-0001'), 'a reordered list is rewritten in the new order');
        $this->assertNotNull(ObfProduct::query()->where('code', 'SYN-0002')->sole()->removed_at, 'a vanished product is marked, never deleted');
        $this->assertSame(2, ObfProductIngredient::query()->whereHas('product', fn ($query) => $query->where('code', 'SYN-0002'))->count());
        $this->assertSame(['en:alcohol-denat', 'en:parfum'], $this->order('SYN-0005'));
        $this->assertSame('2023-11-16', ObfProduct::query()->where('code', 'SYN-0001')->sole()->source_modified_on->toDateString());
        $this->assertSame(['SYN-0002'], $import->report['removed']['listed']);
        $this->assertSame(['ingredients_text', 'source_modified_on'], array_keys($import->report['changed']['listed'][0]['changes']));
    }

    public function test_a_gzip_dump_is_read_like_a_plain_one(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'obf').'.jsonl.gz';
        file_put_contents($path, gzencode($this->fixtureText('obf-synthetic-v2.jsonl')));

        $this->assertSame(0, $this->artisan('etl:obf', ['--file' => $path])->run());

        $this->assertSame(['SYN-0001', 'SYN-0003', 'SYN-0005'], ObfProduct::query()->orderBy('code')->pluck('code')->all());
        $this->assertSame(['Glycerin', 'Aqua', 'Sodium synthetic sulfate'], $this->order('SYN-0001'));
    }

    public function test_a_file_with_no_readable_line_stores_nothing_and_fails_the_run(): void
    {
        $this->assertSame(1, $this->obf('obf-synthetic-invalid.jsonl'));

        $this->assertSame(0, ObfProduct::query()->count());
        $this->assertSame(0, ReferenceImport::query()->count());
    }

    public function test_a_dry_run_keeps_nothing(): void
    {
        $this->assertSame(0, $this->obf('obf-synthetic-v1.jsonl', ['--dry-run' => true]));

        $this->assertSame(0, ObfProduct::query()->count() + ObfProductIngredient::query()->count() + ReferenceImport::query()->count());
    }

    public function test_the_download_reads_the_bulk_dump_once_with_the_generic_user_agent_and_refuses_an_error_page(): void
    {
        Http::fake(['static.openbeautyfacts.org/*' => Http::response('<html>blocked</html>', 200)]);

        $this->assertSame(1, $this->artisan('etl:obf')->run());

        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => $request->url() === config('reference_data.obf.dump_url') && $request->header('User-Agent') === ['formula-lab-reference-import']);
        $this->assertSame(0, ObfProduct::query()->count());
    }

    public function test_the_dataset_is_separate_from_the_reference_and_usage_data(): void
    {
        $this->obf('obf-synthetic-v1.jsonl');

        $this->assertSame(0, CosingEntry::query()->count() + DidEntry::query()->count());
        $this->assertSame('open_beauty_facts', ReferenceDataset::ObfProducts->licenceKey());
        $this->assertTrue(config('reference_data.licences.open_beauty_facts.share_alike'));
        $this->assertFalse(config('reference_data.licences.open_beauty_facts.ships_data'));
    }
}
