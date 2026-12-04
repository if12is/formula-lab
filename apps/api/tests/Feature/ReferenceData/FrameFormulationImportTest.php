<?php

namespace Tests\Feature\ReferenceData;

use App\Enums\ReferenceData\FrameLimitKind;
use App\Enums\ReferenceData\ReferenceDataset;
use App\Models\FrameFormulationLimit;
use App\Models\ReferenceImport;
use App\Support\Clock\Clock;
use App\Support\ReferenceData\FrameFormulationParser;
use App\Support\ReferenceData\FrameFormulationSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsReferenceFixtures;
use Tests\TestCase;

/**
 * E-03: the frame formulation import (`etl:frame-formulations`) from SYNTHETIC pages built in the shape the service uses. No value of the real service
 * is in this file: names and numbers are placeholders, so a test failure can never be mistaken for a regulatory statement.
 */
class FrameFormulationImportTest extends TestCase
{
    use BuildsReferenceFixtures;
    use RefreshDatabase;

    private const BASE = 'https://search.cosmetic-product-notifications.service.gov.uk';

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('en');
        $this->fakeStorage();
        $this->freezeClock();
        Http::fake();
    }

    private function index(): string
    {
        return '<main><div class="govuk-accordion__section"><button>Synthetic category A</button><ul>'
            .'<li><a href="/frame_formulations/91/1/x">91.1 Synthetic formulation one</a></li>'
            .'<li><a href="/frame_formulations/91/2/x">91.2 Synthetic formulation two</a></li></ul></div>'
            .'<div class="govuk-accordion__section"><button>Synthetic category B</button><ul>'
            .'<li><a href="/frame_formulations/92/1/x">92.1 Synthetic formulation three</a></li></ul></div></main>';
    }

    /** @param  list<array{0: string, 1: string, 2?: string}>  $rows  [ingredient, raw maximum, examples] */
    private function formulation(string $number, string $name, string $category, array $rows, string $header = 'Maximum concentration (% w/w)'): string
    {
        $body = '';
        foreach ($rows as $row) {
            $examples = isset($row[2]) ? '<span>Examples: '.$row[2].'</span>' : '';
            $body .= '<tr><td>'.$row[0].$examples.'</td><td>'.$row[1].'</td></tr>';
        }

        return '<main><h1>'.$name.'</h1><dl><dt>Product category</dt><dd>'.$category.'</dd><dt>Frame formulation number</dt><dd>'.$number.'</dd></dl>'
            .'<table><thead><tr><th>Ingredient</th><th>'.$header.'</th></tr></thead><tbody>'.$body.'</tbody></table></main>';
    }

    /** @param  list<array{kind: string, url: string, html: string}>|null  $pages */
    private function snapshot(?array $pages = null): string
    {
        $pages ??= [
            ['kind' => 'index', 'url' => self::BASE.'/frame_formulations', 'html' => $this->index()],
            ['kind' => 'formulation', 'url' => self::BASE.'/frame_formulations/91/1/x', 'html' => $this->formulation('91.1 - 2001', 'Synthetic formulation one', 'Synthetic category A', [['Alpha class', '2.5', 'ex one'], ['Beta class', '10'], ['Water', 'to 100'], ['Odd class', '3,']])],
            ['kind' => 'formulation', 'url' => self::BASE.'/frame_formulations/91/2/x', 'html' => $this->formulation('91.2', 'Synthetic formulation two', 'Synthetic category A', [['Gamma class', '0.5']], 'Maximum concentration')],
        ];
        $path = tempnam(sys_get_temp_dir(), 'frame');
        file_put_contents($path, FrameFormulationSnapshot::build($pages));

        return $path;
    }

    private function import(string $file, array $options = []): int
    {
        return $this->artisan('etl:frame-formulations', ['--file' => $file] + $options)->run();
    }

    public function test_the_parser_keeps_each_value_as_printed_and_classifies_it(): void
    {
        $parsed = app(FrameFormulationParser::class)->parse((string) file_get_contents($this->snapshot()), 'f.html', '2026-12-04');
        $rows = collect($parsed->rows)->keyBy('key');

        $this->assertCount(5, $rows);
        $this->assertSame('2.5', $rows['91.1|Alpha class']['fields']['max_percent']);
        $this->assertSame('ex one', $rows['91.1|Alpha class']['fields']['examples']);
        $this->assertSame(FrameLimitKind::Balance->value, $rows['91.1|Water']['fields']['limit_kind']);
        $this->assertNull($rows['91.1|Water']['fields']['max_percent']);
        $this->assertSame(FrameLimitKind::Unreadable->value, $rows['91.1|Odd class']['fields']['limit_kind']);
        $this->assertSame('3,', $rows['91.1|Odd class']['fields']['max_raw']);
        $this->assertSame('w/w', $rows['91.1|Beta class']['fields']['basis']);
        $this->assertNull($rows['91.2|Gamma class']['fields']['basis'], 'a header that states no basis must not get one');
        $this->assertSame(['91.2'], $parsed->gaps['basis_not_stated']);
        $this->assertSame(1, $parsed->gaps['balance_rows']);
        $this->assertSame(3, $parsed->gaps['formulations_listed']);
        $this->assertSame(2, $parsed->gaps['formulations_read']);
        $this->assertContains('91|Synthetic category A|2|2', $parsed->gaps['coverage_by_category']);
        $this->assertContains('92|Synthetic category B|1|0', $parsed->gaps['coverage_by_category']);
    }

    public function test_the_import_stores_rows_with_source_and_basis_and_a_second_run_changes_nothing(): void
    {
        $file = $this->snapshot();

        $this->assertSame(0, $this->import($file));
        $this->assertSame(5, FrameFormulationLimit::query()->count());
        $alpha = FrameFormulationLimit::query()->where('ingredient', 'Alpha class')->firstOrFail();
        $this->assertSame('2.5', rtrim(rtrim((string) $alpha->max_percent, '0'), '.'));
        $this->assertSame('w/w', $alpha->basis);
        $this->assertSame(self::BASE.'/frame_formulations/91/1/x', $alpha->source_url);
        $this->assertSame(app(Clock::class)->now()->toDateString(), $alpha->retrieved_at->toDateString());
        $this->assertSame('91', $alpha->category_code);

        $before = ReferenceImport::query()->where('dataset', ReferenceDataset::FrameFormulations)->count();
        $this->assertSame(0, $this->import($file));
        $this->assertSame($before, ReferenceImport::query()->where('dataset', ReferenceDataset::FrameFormulations)->count(), 'an identical file is not imported again');
        $this->assertSame(5, FrameFormulationLimit::query()->count());
    }

    public function test_a_changed_and_a_dropped_row_are_recorded_and_the_dropped_one_is_marked_removed(): void
    {
        $this->assertSame(0, $this->import($this->snapshot()));

        $pages = [
            ['kind' => 'index', 'url' => self::BASE.'/frame_formulations', 'html' => $this->index()],
            ['kind' => 'formulation', 'url' => self::BASE.'/frame_formulations/91/1/x', 'html' => $this->formulation('91.1 - 2001', 'Synthetic formulation one', 'Synthetic category A', [['Alpha class', '4'], ['Beta class', '10'], ['Water', 'to 100'], ['Odd class', '3,']])],
            ['kind' => 'formulation', 'url' => self::BASE.'/frame_formulations/91/2/x', 'html' => $this->formulation('91.2', 'Synthetic formulation two', 'Synthetic category A', [['Delta class', '1']])],
        ];
        $this->assertSame(0, $this->import($this->snapshot($pages)));

        $this->assertSame('4', rtrim(rtrim((string) FrameFormulationLimit::query()->where('ingredient', 'Alpha class')->value('max_percent'), '0'), '.'));
        $this->assertNotNull(FrameFormulationLimit::query()->where('ingredient', 'Gamma class')->value('removed_at'));
        $this->assertNull(FrameFormulationLimit::query()->where('ingredient', 'Delta class')->value('removed_at'));
        $quality = ReferenceImport::query()->where('dataset', ReferenceDataset::FrameFormulations)->newestFirst()->firstOrFail()->quality;
        $this->assertTrue($quality['needs_attention']);
    }

    public function test_dry_run_keeps_nothing(): void
    {
        $this->assertSame(0, $this->import($this->snapshot(), ['--dry-run' => true]));

        $this->assertSame(0, FrameFormulationLimit::query()->count());
    }

    public function test_a_page_without_its_table_fails_the_import_and_stores_nothing(): void
    {
        $pages = [
            ['kind' => 'index', 'url' => self::BASE.'/frame_formulations', 'html' => $this->index()],
            ['kind' => 'formulation', 'url' => self::BASE.'/frame_formulations/91/1/x', 'html' => '<main><h1>Changed layout</h1></main>'],
        ];

        $this->assertNotSame(0, $this->import($this->snapshot($pages)));
        $this->assertSame(0, FrameFormulationLimit::query()->count());
    }

    public function test_a_file_that_is_not_a_snapshot_fails(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'frame');
        file_put_contents($path, '<html>not a snapshot</html>');

        $this->assertNotSame(0, $this->import($path));
        $this->assertSame(0, FrameFormulationLimit::query()->count());
    }

    public function test_the_snapshot_round_trips_and_keeps_only_the_main_element(): void
    {
        $this->assertSame('<main>x</main>', FrameFormulationSnapshot::mainElement('<html><body><form token="1"></form><main>x</main><footer>y</footer></body></html>'));
        $this->assertNull(FrameFormulationSnapshot::mainElement('<html></html>'));

        $pages = [['kind' => 'index', 'url' => 'https://example.test/a', 'html' => '<main>i</main>'], ['kind' => 'formulation', 'url' => 'https://example.test/b', 'html' => '<main>f</main>']];
        $this->assertSame($pages, FrameFormulationSnapshot::split(FrameFormulationSnapshot::build($pages)));
    }

    public function test_the_tab_lists_filters_and_reports_coverage(): void
    {
        $this->assertSame(0, $this->import($this->snapshot()));

        $this->get(route('reference-data.show', ['view' => 'frame']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('view', 'frame')->has('list.rows', 5)->where('coverage.imported', true)->where('coverage.listed', 3)->where('coverage.read', 2));
        $this->get(route('reference-data.show', ['view' => 'frame', 'kind' => 'balance']))->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.ingredient', 'Water'));
        $this->get(route('reference-data.show', ['view' => 'frame', 'search' => 'gamma']))->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.basis', null));
        $this->get(route('reference-data.show', ['view' => 'frame', 'max_min' => '5']))->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.ingredient', 'Beta class'));
    }

    public function test_the_tab_renders_before_any_import(): void
    {
        $this->get(route('reference-data.show', ['view' => 'frame']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('list.rows', 0)->where('coverage.imported', false)->where('importCommand', 'php artisan etl:frame-formulations'));
    }

    public function test_the_licence_is_not_confirmed_and_the_data_is_not_shipped(): void
    {
        $entry = config('reference_data.licences.frame_formulations');

        $this->assertNull($entry['licence']);
        $this->assertFalse($entry['verified']);
        $this->assertFalse($entry['ships_data']);
    }
}
