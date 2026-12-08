<?php

namespace Tests\Feature\ReferenceData;

use App\Actions\ReferenceData\ExportLicenceRegisterAction;
use App\Enums\ReferenceData\LicenceExportFormat;
use App\Enums\ReferenceData\ReferenceDataset;
use App\Models\ReferenceImport;
use App\Services\ReferenceData\LicenceRegisterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** E-12: the licence register: every imported dataset has an entry, nothing is assumed, it is shown on the screen and exported. */
class LicenceRegisterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('en');
    }

    public function test_every_reference_dataset_has_a_register_entry_with_all_the_fields(): void
    {
        $entries = collect(app(LicenceRegisterService::class)->entries())->keyBy('key');

        foreach (ReferenceDataset::cases() as $dataset) {
            $this->assertTrue($entries->has($dataset->value), "{$dataset->value} has no licence register entry");
            $entry = $entries[$dataset->value];
            $this->assertNotSame('', $entry['source']);
            $this->assertNotSame('', $entry['attribution'], "{$dataset->value} has no attribution text");
            $this->assertNotNull($entry['publisher']);
            $this->assertArrayHasKey('licence', $entry);
            $this->assertArrayHasKey('share_alike', $entry);
            $this->assertIsBool($entry['ships_data']);
            $this->assertIsBool($entry['verified']);
            $this->assertNotNull($dataset->confidence());
        }
    }

    public function test_the_register_never_assumes_a_licence_nobody_read(): void
    {
        foreach (app(LicenceRegisterService::class)->entries() as $entry) {
            if ($entry['licence'] === null) {
                $this->assertFalse($entry['verified'], "{$entry['key']}: a null licence cannot be verified");
                $this->assertNull($entry['share_alike'], "{$entry['key']}: share-alike is unknown when the licence was not read");
            }
        }
    }

    public function test_the_odbl_sources_are_share_alike_and_do_not_ship(): void
    {
        $entries = collect(app(LicenceRegisterService::class)->entries())->keyBy('key');

        // E-08: soapformulator.com has its importer now; its entry is the dataset's own, and its licence was read from the publisher's pages on 2026-12-08.
        $soap = $entries['soap_oils'];
        $this->assertSame('ODbL 1.0', $soap['licence']);
        $this->assertTrue($soap['share_alike']);
        $this->assertFalse($soap['ships_data']);
        $this->assertNull(config('reference_data.licences.soapformulator.ships_decision'), 'whether it may ever ship is the owner\'s decision');
        $this->assertTrue($soap['verified']);
        $this->assertSame('L6_community', $soap['confidence']);
        $this->assertSame('not_imported', $soap['status']);
        $this->assertFalse($entries->has('soapformulator'), 'it is no longer only planned');

        // E-09: Open Beauty Facts has an importer now; its register entry is the dataset's own, keyed by the dataset value.
        $obf = $entries['obf_products'];
        $this->assertStringContainsString('ODbL', $obf['licence']);
        $this->assertStringContainsString('DbCL', $obf['licence']);
        $this->assertTrue($obf['share_alike']);
        $this->assertFalse($obf['ships_data']);
        $this->assertNull(config('reference_data.licences.open_beauty_facts.ships_decision'), 'whether it may ever ship is the owner\'s decision');
        $this->assertTrue($obf['verified'], 'the publisher\'s data and terms pages were read on 2026-12-08');
        $this->assertStringContainsString('Share-Alike', $obf['statement']);
        $this->assertSame('L6_community', $obf['confidence']);
        $this->assertSame('not_imported', $obf['status']);
        $this->assertFalse($entries->has('open_beauty_facts'));
    }

    public function test_the_codex_dataset_is_confidence_l3_and_the_regulatory_ones_l4(): void
    {
        $this->assertSame('L3_standard', ReferenceDataset::CodexOils->confidence());
        $this->assertSame('L4_regulatory_db', ReferenceDataset::DidList->confidence());
        $this->assertSame('L4_regulatory_db', ReferenceDataset::CosingAnnexIII->confidence());
    }

    public function test_an_imported_dataset_shows_its_last_import_in_the_register(): void
    {
        ReferenceImport::factory()->create(['dataset' => ReferenceDataset::CodexOils, 'document_version' => 'SYNTHETIC', 'rows_read' => 4]);

        $entry = collect(app(LicenceRegisterService::class)->entries())->firstWhere('key', 'codex_oils');

        $this->assertSame(['imported', 'SYNTHETIC', 4], [$entry['status'], $entry['version'], $entry['rows_read']]);
        $this->assertSame('not_imported', collect(app(LicenceRegisterService::class)->entries())->firstWhere('key', 'did_list')['status']);
    }

    public function test_the_register_tab_lists_filters_and_searches_the_entries(): void
    {
        $show = fn (array $query) => $this->get(route('reference-data.show', ['view' => 'licences'] + $query));
        $total = count(ReferenceDataset::cases()) + count(config('reference_data.planned_licences'));

        $show([])->assertInertia(fn (Assert $page) => $page->component('ReferenceData/Index')->where('view', 'licences')->has('list.rows', $total)->where('list.meta.total', $total)->where('licence', null));
        $show(['status' => 'planned'])->assertInertia(fn (Assert $page) => $page->has('list.rows', count(config('reference_data.planned_licences'))));
        $show(['share_alike' => 'yes'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 2));
        $show(['share_alike' => 'unknown'])->assertInertia(fn (Assert $page) => $page->has('list.rows', count(ReferenceDataset::cases()) - 3)); // OBF and soapformulator say yes, Codex (FAO terms, E-02) says no
        $show(['ships' => 'yes'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 2)->where('list.rows.0.ships_data', true));
        $show(['search' => 'open beauty'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.key', 'obf_products')->where('list.rows.0.status', 'not_imported'));
        $show(['verified' => 'yes'])->assertInertia(fn (Assert $page) => $page->has('list.rows', 3)->where('list.rows.0.key', 'codex_oils')->where('list.rows.1.key', 'obf_products')->where('list.rows.2.key', 'soap_oils'));
        $show(['per' => 10, 'page' => 2])->assertInertia(fn (Assert $page) => $page->has('list.rows', $total - 10));
        $show(['sort' => 'status', 'dir' => 'desc'])->assertInertia(fn (Assert $page) => $page->where('list.rows.0.status', 'not_imported'));
    }

    public function test_the_register_is_exported_as_csv_markdown_and_json(): void
    {
        $csv = $this->get(route('reference-data.licences.export', ['format' => 'csv']));
        $csv->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="licence-register.csv"');
        $this->assertStringStartsWith("\xEF\xBB\xBFkey,source,dataset,publisher,url,licence,share_alike,ships_data", $csv->getContent());
        $this->assertSame(count(ReferenceDataset::cases()) + count(config('reference_data.planned_licences')) + 1, count(array_filter(explode("\n", trim($csv->getContent())))));
        $this->assertStringContainsString('Open Beauty Facts products sold in Egypt', $csv->getContent());
        $this->assertStringContainsString('DbCL', $csv->getContent());

        $markdown = $this->get(route('reference-data.licences.export', ['format' => 'md']))->assertOk()->getContent();
        $this->assertStringContainsString('# Licence register of the reference data', $markdown);
        $this->assertStringContainsString('Share-alike: Yes', $markdown);

        $json = $this->get(route('reference-data.licences.export', ['format' => 'json']))->assertOk()->json();
        $this->assertCount(count(ReferenceDataset::cases()) + count(config('reference_data.planned_licences')), $json);
        $this->assertContains('codex_oils', array_column($json, 'dataset'));

        $this->get('/reference-data/licences/export/xml')->assertNotFound();
    }

    public function test_the_command_prints_and_writes_the_register_and_the_committed_copy_is_current(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'lic');
        $this->artisan('reference:licences', ['--format' => 'md', '--write' => $path])->assertSuccessful();
        $this->assertSame(app(ExportLicenceRegisterAction::class)(LicenceExportFormat::Markdown), file_get_contents($path));
        $this->artisan('reference:licences', ['--format' => 'xml'])->assertFailed();

        $committed = base_path('../../docs/licence-register.md');
        $this->assertFileExists($committed);
        $this->assertSame(app(ExportLicenceRegisterAction::class)(LicenceExportFormat::Markdown), file_get_contents($committed), 'docs/licence-register.md is out of date: run php artisan reference:licences --write=../../docs/licence-register.md');
    }
}
