<?php

namespace Tests\Feature\ReferenceData;

use App\Actions\ReferenceData\CollectBaseSubstanceCasAction;
use App\Enums\ReferenceData\PubchemLookupStatus;
use App\Models\PubchemCompound;
use App\Models\ReferenceImport;
use App\Models\Substance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsReferenceFixtures;
use Tests\TestCase;

/**
 * E-04: the PubChem importer. The fixtures in tests/fixtures/pubchem are REAL PUG REST answers read on 2026-12-08 (glycerol 56-81-5, sodium laureth
 * sulfate 9004-82-4 which five compounds name, 68585-34-2 which PubChem has no compound for); the synonym lists are cut to a few names as the file
 * names say (the CAS number is kept in each). `real-2026-12-08-snapshot-5-cas.json` is the importer's own snapshot of five of the 38 base CAS numbers
 * of that day's run. Everything else (substances with their own values) is SYNTHETIC.
 */
class PubchemImportTest extends TestCase
{
    use BuildsReferenceFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('en');
        $this->fakeStorage();
        $this->freezeClock();
        config(['reference_data.pubchem.delay_ms' => 0, 'reference_data.pubchem.retry_backoff_ms' => 0, 'reference_data.pubchem.base_substance_files' => []]);
    }

    private function pubchem(array $options = []): int
    {
        return $this->artisan('etl:pubchem', $options)->run();
    }

    private function snapshot(array $options = []): int
    {
        return $this->pubchem(['--file' => base_path('tests/fixtures/pubchem/real-2026-12-08-snapshot-5-cas.json')] + $options);
    }

    private function real(string $name): string
    {
        return (string) file_get_contents(base_path("tests/fixtures/pubchem/real-2026-12-08-{$name}.json"));
    }

    public function test_a_confirmed_compound_keeps_its_formula_weight_names_cid_source_and_confidence(): void
    {
        $this->assertSame(0, $this->snapshot());

        $glycerol = PubchemCompound::query()->where('cas', '56-81-5')->sole();
        $this->assertSame(PubchemLookupStatus::Found, $glycerol->lookup_status);
        $this->assertSame([753, 'C3H8O3', '92.09', 'propane-1,2,3-triol', 'Glycerol'], [$glycerol->cid, $glycerol->molecular_formula, $glycerol->molecular_weight, $glycerol->iupac_name, $glycerol->title]);
        $this->assertSame('https://pubchem.ncbi.nlm.nih.gov/compound/753', $glycerol->source_url);
        $this->assertSame('2030-04-05', $glycerol->retrieved_at->toDateString());
        $this->assertSame('L4_regulatory_db', $glycerol->confidence);
        $this->assertSame([], $glycerol->candidates);
        $this->assertSame('46.07', PubchemCompound::query()->where('cas', '64-17-5')->sole()->molecular_weight);
    }

    public function test_no_compound_or_several_compounds_take_no_value_and_are_listed_for_review(): void
    {
        $this->snapshot();

        $missing = PubchemCompound::query()->where('cas', '68585-34-2')->sole();
        $this->assertSame(PubchemLookupStatus::NotFound, $missing->lookup_status);
        $this->assertSame([null, null, null, null], [$missing->cid, $missing->molecular_weight, $missing->molecular_formula, $missing->title]);

        $several = PubchemCompound::query()->where('cas', '9004-82-4')->sole();
        $this->assertSame(PubchemLookupStatus::Ambiguous, $several->lookup_status);
        $this->assertNull($several->molecular_weight, 'a representative structure of a polymer is not taken as its weight');
        $this->assertCount(5, $several->candidates);
        $this->assertSame('23665884', $several->candidates[0]['cid']);

        $quality = ReferenceImport::query()->sole()->quality;
        $this->assertSame(['pubchem_ambiguous'], array_column($quality['conflicts']['listed'], 'kind'));
        $this->assertSame(5, $quality['counts']['read']);
        $this->assertEquals(['field' => 'cid', 'null' => 2, 'total' => 5], $quality['nulls'][0]);
    }

    public function test_the_run_is_idempotent_and_a_cas_that_leaves_the_list_is_marked_removed_not_deleted(): void
    {
        $this->snapshot();
        $this->snapshot();

        $this->assertSame(1, ReferenceImport::query()->count(), 'the same file is not imported twice');

        $this->snapshot(['--force' => true]);
        $import = ReferenceImport::query()->newestFirst()->first();
        $this->assertSame([5, 0, 0, 0, 5], [$import->rows_read, $import->rows_new, $import->rows_changed, $import->rows_removed, $import->rows_unchanged]);

        $smaller = tempnam(sys_get_temp_dir(), 'pubchem').'.json';
        $data = json_decode((string) file_get_contents(base_path('tests/fixtures/pubchem/real-2026-12-08-snapshot-5-cas.json')), true);
        $data['entries'] = array_values(array_filter($data['entries'], fn (array $entry): bool => $entry['cas'] !== '64-17-5'));
        file_put_contents($smaller, json_encode($data));
        $this->pubchem(['--file' => $smaller]);

        $this->assertNotNull(PubchemCompound::query()->where('cas', '64-17-5')->sole()->removed_at);
        $this->assertSame(5, PubchemCompound::query()->count());
    }

    public function test_empty_values_of_our_substance_are_filled_and_marked_but_a_value_we_hold_is_never_overwritten(): void
    {
        $empty = Substance::query()->create(['cas' => '56-81-5', 'name_en' => 'Synthetic glycerine row']);
        $held = Substance::query()->create(['cas' => '64-17-5', 'name_en' => 'Synthetic ethanol row', 'mw' => '46.5', 'formula' => 'C2H5OH']);

        $this->snapshot();

        $empty->refresh();
        $this->assertSame(['92.09', 'C3H8O3'], [$empty->mw, $empty->formula]);
        $compound = PubchemCompound::query()->where('cas', '56-81-5')->sole();
        $this->assertSame(['mw', 'formula'], $compound->applied_fields);
        $this->assertSame($empty->getKey(), $compound->substance_id);

        $held->refresh();
        $this->assertSame(['46.5', 'C2H5OH'], [$held->mw, $held->formula], 'our own values stay');
        $this->assertSame([], PubchemCompound::query()->where('cas', '64-17-5')->sole()->applied_fields);

        $conflicts = collect(ReferenceImport::query()->sole()->quality['conflicts']['listed'])->keyBy('kind');
        $this->assertStringContainsString('ours 46.5, PubChem 46.07', $conflicts['pubchem_mw_differs']['detail'], 'beyond rounding: 46.5 against 46.07 at one decimal is 46.5 against 46.1');
        $this->assertStringContainsString('ours C2H5OH, PubChem C2H6O', $conflicts['pubchem_formula_differs']['detail'], 'a structural formula and the molecular formula are different texts: listed for review, not decided');
    }

    public function test_a_weight_that_only_differs_by_rounding_is_not_a_conflict(): void
    {
        Substance::query()->create(['cas' => '56-81-5', 'mw' => '92.1', 'formula' => 'C3H8O3']);

        $this->snapshot();

        $kinds = array_column(ReferenceImport::query()->sole()->quality['conflicts']['listed'], 'kind');
        $this->assertSame(['pubchem_ambiguous'], $kinds, '92.1 against 92.09 is the same at one decimal and the formula agrees: only the polymer lookup is listed');
    }

    public function test_the_lookup_reads_pug_rest_with_the_generic_agent_two_requests_per_cas_and_confirms_the_cas_in_the_synonyms(): void
    {
        Substance::query()->create(['cas' => '56-81-5']);
        Http::fake([
            '*/compound/name/56-81-5/property/*' => Http::response($this->real('properties-56-81-5'), 200),
            '*/compound/name/56-81-5/synonyms/*' => Http::response($this->real('synonyms-56-81-5-first-12'), 200),
            '*/compound/name/9004-82-4/property/*' => Http::response($this->real('properties-9004-82-4'), 200),
            '*/compound/name/9004-82-4/synonyms/*' => Http::response($this->real('synonyms-9004-82-4-trimmed'), 200),
            '*/compound/name/68585-34-2/property/*' => Http::response($this->real('properties-68585-34-2-not-found'), 404),
        ]);

        $this->assertSame(0, $this->pubchem(['--cas' => ['9004-82-4', '68585-34-2']]));

        Http::assertSentCount(5);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('User-Agent', 'formula-lab-reference-import') && str_starts_with($request->url(), 'https://pubchem.ncbi.nlm.nih.gov/rest/pug/compound/name/'));
        $this->assertSame(['56-81-5' => 'found', '68585-34-2' => 'not_found', '9004-82-4' => 'ambiguous'], PubchemCompound::query()->orderBy('cas')->get()->mapWithKeys(fn (PubchemCompound $row): array => [$row->cas => $row->lookup_status->value])->all());
        $this->assertSame('92.09', Substance::query()->where('cas', '56-81-5')->sole()->mw);
        $this->assertSame('pubchem-snapshot.json', ReferenceImport::query()->sole()->file_name);
    }

    public function test_a_compound_whose_names_do_not_list_the_cas_is_unverified_and_gives_no_value(): void
    {
        Http::fake([
            '*/property/*' => Http::response($this->real('properties-56-81-5'), 200),
            '*/synonyms/*' => Http::response(['InformationList' => ['Information' => [['CID' => 753, 'Synonym' => ['glycerol', 'glycerin']]]]], 200),
        ]);

        $this->pubchem(['--cas' => ['56-81-5']]);

        $row = PubchemCompound::query()->sole();
        $this->assertSame(PubchemLookupStatus::Unverified, $row->lookup_status);
        $this->assertNull($row->molecular_weight);
        $this->assertSame(['pubchem_unverified'], array_column(ReferenceImport::query()->sole()->quality['conflicts']['listed'], 'kind'));
    }

    public function test_a_throttled_answer_is_retried_and_a_persistent_failure_stops_the_run_without_writing_anything(): void
    {
        Http::fake([
            '*/property/*' => Http::sequence()->push('busy', 503)->push($this->real('properties-56-81-5'), 200),
            '*/synonyms/*' => Http::response($this->real('synonyms-56-81-5-first-12'), 200),
        ]);
        $this->assertSame(0, $this->pubchem(['--cas' => ['56-81-5']]));
        $this->assertSame(1, PubchemCompound::query()->count());

        Http::fake(['*' => Http::response('down', 503)]);
        $this->assertSame(1, $this->pubchem(['--cas' => ['64-17-5']]));
        $this->assertSame(1, PubchemCompound::query()->count());
    }

    public function test_the_base_list_takes_every_cas_of_the_places_that_name_them_once_and_skips_what_is_not_a_cas(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'base').'.json';
        file_put_contents($file, '{"a": "56-81-5 and 64-17-5", "date": "2026-12-04", "bad": "56-81-6"}');
        config(['reference_data.pubchem.base_substance_files' => [$file]]);
        Substance::query()->create(['cas' => '56-81-5']);
        Substance::query()->create(['cas' => '7732-18-5']);

        $list = app(CollectBaseSubstanceCasAction::class)(['64-17-5', 'not a cas']);

        $this->assertSame(['56-81-5', '64-17-5', '7732-18-5'], $list['cas']);
        $this->assertEqualsCanonicalizing(['56-81-6', 'not a cas'], $list['skipped'], 'a wrong check digit is not looked up');
    }

    public function test_a_dry_run_keeps_nothing(): void
    {
        $this->assertSame(0, $this->snapshot(['--dry-run' => true]));

        $this->assertSame(0, PubchemCompound::query()->count());
        $this->assertSame(0, ReferenceImport::query()->count());
    }
}
