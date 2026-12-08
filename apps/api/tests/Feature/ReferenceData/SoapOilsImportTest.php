<?php

namespace Tests\Feature\ReferenceData;

use App\Enums\ReferenceData\ReferenceDataset;
use App\Enums\ReferenceData\ReviewStatus;
use App\Models\CodexOilValue;
use App\Models\ReferenceImport;
use App\Models\SoapOilRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsReferenceFixtures;
use Tests\TestCase;

/**
 * E-08: the soapformulator.com importer on SYNTHETIC files in the real file's shape (made-up oils and numbers, never the publisher's data): the fields as
 * printed, nulls kept as nulls, the Codex flag, idempotency, the licence guard, and the quality report's comparison with the Codex ranges.
 */
class SoapOilsImportTest extends TestCase
{
    use BuildsReferenceFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('en');
        $this->fakeStorage();
        $this->freezeClock();
        Http::preventStrayRequests();
    }

    private function soap(string $fixture, array $options = []): int
    {
        return $this->artisan('etl:soap-oils', ['--file' => $this->fixturePath($fixture)] + $options)->run();
    }

    private function record(string $key): SoapOilRecord
    {
        return SoapOilRecord::query()->where('oil_key', $key)->sole();
    }

    private function theImport(): ReferenceImport
    {
        return ReferenceImport::query()->where('dataset', ReferenceDataset::SoapOils)->sole();
    }

    private function codex(string $oil, string $property, ?string $min, ?string $max, array $extra = []): CodexOilValue
    {
        return CodexOilValue::factory()->create(['oil_key' => $oil, 'property' => $property, 'min_value' => $min, 'max_value' => $max, 'unit' => 'synthetic unit', 'source_page' => 'p. 9', 'review_status' => ReviewStatus::Reviewed] + $extra);
    }

    public function test_the_values_are_stored_exactly_as_the_file_prints_them_with_source_confidence_and_day_read(): void
    {
        $this->assertSame(0, $this->soap('soap-oils-synthetic-v1.json'));

        $this->assertSame(['synthetic-fat-c', 'synthetic-oil-a', 'synthetic-oil-b', 'synthetic-wax-d'], SoapOilRecord::query()->orderBy('oil_key')->pluck('oil_key')->all());
        $a = $this->record('synthetic-oil-a');
        $this->assertSame(['100', null, '110'], [$a->sap_min, $a->sap_typical, $a->sap_max]);
        $this->assertSame([null, '50', null], [$a->iodine_min, $a->iodine_typical, $a->iodine_max]);
        $this->assertEquals(['lauric' => ['min' => '40', 'max' => '50', 'typical' => null], 'palmitic' => ['min' => null, 'max' => null, 'typical' => '10']], $a->fatty_acids, 'the acid names are the publisher\'s, the values as printed');
        $this->assertSame(['0000-00-0'], $a->cas);
        $this->assertSame('oil', $a->category->value);
        $this->assertSame('L6_community', $a->confidence);
        $this->assertSame('2030-04-05', $a->retrieved_at->toDateString());
        $this->assertSame('https://soapformulator.com/oils/synthetic-oil-a', $a->source_url, 'the record page of the publisher');
        $this->assertSame('https://example.test/synthetic-fixture/Synthetic-standard-A', $a->primary_url);

        $c = $this->record('synthetic-fat-c');
        $this->assertEquals(['min' => '10.5', 'max' => '12.25', 'typical' => '11.4'], $c->fatty_acids['stearic'], 'decimals keep their digits');
        $this->assertSame(['200', null, null], [$c->sap_min, $c->sap_max, $c->sap_typical], 'a minimum with no maximum stays one-sided');
    }

    public function test_a_value_the_file_leaves_out_is_null_and_the_gaps_say_so(): void
    {
        $this->soap('soap-oils-synthetic-v1.json');

        $wax = $this->record('synthetic-wax-d');
        $this->assertSame([null, null, null, null, null, null], [$wax->sap_min, $wax->sap_typical, $wax->sap_max, $wax->iodine_min, $wax->iodine_typical, $wax->iodine_max]);
        $this->assertSame([[], null], [$wax->fatty_acids, $wax->inci]);

        $gaps = $this->theImport()->gaps;
        $this->assertSame(['synthetic-wax-d'], $gaps['no_sap']);
        $this->assertSame(['synthetic-oil-b', 'synthetic-wax-d'], $gaps['no_iodine']);
        $this->assertSame(['synthetic-oil-b', 'synthetic-wax-d'], $gaps['no_fatty_acids']);
        $this->assertSame(['synthetic-oil-b'], $gaps['disputed']);
        $this->assertSame(['synthetic-fat-c'], $gaps['not_for_soap']);
        $this->assertSame(1, $gaps['primary_is_codex']);
        $this->assertSame(1, $gaps['no_inci']);
        $this->assertSame(3, $gaps['no_cas']);
    }

    public function test_the_publishers_cautions_are_kept_verbatim_and_a_codex_primary_document_is_flagged(): void
    {
        $this->soap('soap-oils-synthetic-v1.json');

        $this->assertSame('SYNTHETIC caution: two made-up figures disagree.', $this->record('synthetic-oil-b')->disputed_note);
        $this->assertSame('SYNTHETIC reason this record stays out of the calculator.', $this->record('synthetic-fat-c')->not_for_soap_note);
        $this->assertTrue($this->record('synthetic-oil-a')->primary_is_codex);
        $this->assertFalse($this->record('synthetic-oil-b')->primary_is_codex);
    }

    public function test_the_same_file_again_changes_nothing_and_a_new_file_reports_new_changed_removed(): void
    {
        $this->soap('soap-oils-synthetic-v1.json');
        $this->assertSame(0, $this->soap('soap-oils-synthetic-v1.json'));
        $this->assertSame(1, ReferenceImport::query()->count(), 'a byte-identical file changes nothing');

        $this->assertSame(0, $this->soap('soap-oils-synthetic-v2.json'));

        $import = ReferenceImport::query()->newestFirst()->first();
        $this->assertSame([4, 1, 1, 1, 2], [$import->rows_read, $import->rows_new, $import->rows_changed, $import->rows_removed, $import->rows_unchanged]);
        $this->assertSame('112', $this->record('synthetic-oil-a')->sap_max);
        $this->assertEquals(['sap_max' => ['old' => '110', 'new' => '112']], $import->report['changed']['listed'][0]['changes'], 'only the field that moved is named (the acid names reordered by jsonb are not a change)');
        $this->assertNotNull($this->record('synthetic-wax-d')->removed_at, 'a record that left the file is marked, never deleted');
        $this->assertSame(['synthetic-wax-d'], $import->report['removed']['listed']);
        $this->assertNotNull($this->record('synthetic-butter-e'));
    }

    public function test_a_file_with_a_range_the_wrong_way_round_or_a_bad_key_stores_nothing_and_fails_the_run(): void
    {
        $this->assertSame(1, $this->soap('soap-oils-synthetic-invalid.json'));

        $this->assertSame([0, 0], [SoapOilRecord::query()->count(), ReferenceImport::query()->count()]);
    }

    public function test_a_file_that_no_longer_names_odbl_is_refused_until_its_terms_have_been_read(): void
    {
        $this->assertSame(1, $this->soap('soap-oils-synthetic-other-licence.json'));

        $this->assertSame(0, SoapOilRecord::query()->count());
    }

    public function test_a_dry_run_keeps_nothing(): void
    {
        $this->assertSame(0, $this->soap('soap-oils-synthetic-v1.json', ['--dry-run' => true]));

        $this->assertSame(0, SoapOilRecord::query()->count() + ReferenceImport::query()->count());
    }

    public function test_the_download_reads_the_one_json_file_with_the_generic_user_agent_and_refuses_an_error_page(): void
    {
        Http::fake(['soapformulator.com/*' => Http::response('<html>blocked</html>', 200)]);

        $this->assertSame(1, $this->artisan('etl:soap-oils')->run());

        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://soapformulator.com/data/oils.json' && $request->header('User-Agent') === ['formula-lab-reference-import']);
        $this->assertSame(0, SoapOilRecord::query()->count());
    }

    public function test_the_download_of_a_json_file_is_imported(): void
    {
        Http::fake(['soapformulator.com/*' => Http::response($this->fixtureText('soap-oils-synthetic-v1.json'), 200)]);

        $this->assertSame(0, $this->artisan('etl:soap-oils')->run());

        $this->assertSame(4, SoapOilRecord::query()->count());
        $this->assertSame('https://soapformulator.com/data/oils.json', $this->theImport()->source_url);
    }

    public function test_with_no_codex_range_stored_the_quality_report_compares_nothing_and_lists_no_conflict(): void
    {
        $this->soap('soap-oils-synthetic-v1.json');

        $quality = $this->theImport()->quality;
        $nulls = collect($quality['nulls'])->keyBy('field');
        $this->assertSame(4, $quality['current_rows']);
        $this->assertSame([1, 4], [$nulls['sap']['null'], $nulls['sap']['total']]);
        $this->assertSame([2, 2, 1, 3], [$nulls['iodine']['null'], $nulls['fatty_acids']['null'], $nulls['inci']['null'], $nulls['cas']['null']]);
        $this->assertSame(0, $quality['conflicts']['count'], 'nothing to compare is not agreement, and it is not a conflict either');
    }

    public function test_the_quality_report_marks_every_property_that_disagrees_with_a_codex_range(): void
    {
        $this->codex('synthetic-oil-a', 'sap', '100', '110');               // identical to soap 100..110: consistent
        $this->codex('synthetic-oil-a', 'fa:C12:0', '45', '55');            // soap lauric 40..50 reaches below 45: partial
        $this->codex('synthetic-oil-a', 'fa:c16:0', '20', '30');            // soap palmitic typical 10 is below 20 (code case ignored): conflict
        $this->codex('synthetic-oil-b', 'sap', '140', '149');               // soap typical 150 is above 149: conflict
        $this->codex('synthetic-oil-b', 'density', '0.9', '0.95');          // soap states no density: not compared
        $this->codex('synthetic-fat-c', 'iodine', '35', '60');              // soap 30..40 straddles 35: partial
        $this->codex('synthetic-other-oil', 'sap', '1', '2');               // an oil the publisher does not list: ignored
        $this->codex('synthetic-wax-d', 'sap', '1', '2', ['removed_at' => '2030-01-01 00:00:00']); // a removed Codex row: ignored

        $this->soap('soap-oils-synthetic-v1.json');

        $conflicts = collect($this->theImport()->quality['conflicts']['listed'])->keyBy('label');
        $this->assertSame(4, $this->theImport()->quality['conflicts']['count']);
        $this->assertSame('soap_codex_partial', $conflicts['synthetic-oil-a fa:C12:0']['kind']);
        $this->assertSame('soap_codex_conflict', $conflicts['synthetic-oil-a fa:C16:0']['kind']);
        $this->assertSame('soap_codex_conflict', $conflicts['synthetic-oil-b sap']['kind']);
        $this->assertSame('soap_codex_partial', $conflicts['synthetic-fat-c iodine']['kind']);
        $this->assertSame('soapformulator typical 150; Codex CXS 210 140 to 149 synthetic unit (p. 9)', $conflicts['synthetic-oil-b sap']['detail']);
        $this->assertTrue($this->theImport()->quality['needs_attention']);
    }

    public function test_the_dataset_is_an_internal_l6_reference_with_its_licence_read_and_never_shipped(): void
    {
        $licence = config('reference_data.licences.soapformulator');

        $this->assertSame('soapformulator', ReferenceDataset::SoapOils->licenceKey());
        $this->assertSame('L6_community', ReferenceDataset::SoapOils->confidence());
        $this->assertSame('ODbL 1.0', $licence['licence']);
        $this->assertTrue($licence['share_alike']);
        $this->assertTrue($licence['verified']);
        $this->assertFalse($licence['ships_data']);
        $this->assertNull($licence['ships_decision'], 'whether it may ever ship is the owner\'s decision');
        $this->assertStringContainsString('free to reuse under the ODbL', $licence['statement']);
        $this->assertStringContainsString('with attribution', $licence['statement']);
    }
}
