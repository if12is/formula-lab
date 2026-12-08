<?php

namespace Tests\Feature\ReferenceData;

use App\Enums\Confidence;
use App\Enums\ReferenceData\ReviewStatus;
use App\Enums\ReferenceData\SoapCodexVerdict;
use App\Models\CodexOilValue;
use App\Models\SoapOilRecord;
use App\Services\ReferenceData\SoapCodexComparisonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsReferenceFixtures;
use Tests\TestCase;

/**
 * E-02: the REAL Codex table rows (database/data/codex-alinorm-99-17.csv, read from ALINORM 99/17 Appendix II and III by
 * scripts/extract-codex-alinorm-9917.py on 2026-12-08 and checked by eye on the rendered PDF pages 38, 39, 43, 51 and 52). The expected numbers below
 * were read off those pages by hand, not taken from the file. The soap records in the comparison test are real-shape: the same numbers the
 * soapformulator.com data file carried on 2026-12-08 for these oils (an invented record would prove nothing about the comparison).
 */
class CodexAlinormImportTest extends TestCase
{
    use BuildsReferenceFixtures;
    use RefreshDatabase;

    private const FILE = 'database/data/codex-alinorm-99-17.csv';

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('en');
        $this->fakeStorage();
        $this->freezeClock();
        Http::fake();
        $this->assertSame(0, $this->artisan('etl:codex', ['--file' => base_path(self::FILE)])->run());
    }

    private function codex(string $standard, string $oil, string $property): CodexOilValue
    {
        return CodexOilValue::query()->where('standard', $standard)->where('oil_key', $oil)->where('property', $property)->sole();
    }

    public function test_every_stored_row_has_its_page_url_version_and_stays_unreviewed_at_level_l3(): void
    {
        $this->assertSame(492, CodexOilValue::query()->count());
        $this->assertSame(0, CodexOilValue::query()->where('review_status', '!=', ReviewStatus::NeedsReview->value)->count());
        $this->assertSame(0, CodexOilValue::query()->whereNull('source_page')->orWhereNull('source_url')->orWhereNull('document_version')->count());
        $this->assertSame(['L3_standard'], CodexOilValue::query()->distinct()->pluck('confidence')->map(fn ($c) => $c instanceof Confidence ? $c->value : $c)->all());
        $this->assertStringContainsString('NOT the current', (string) $this->codex('cxs_210', 'arachis-oil', 'sap')->document_version);
    }

    public function test_numbers_read_by_eye_from_table_2_and_the_animal_fat_table(): void
    {
        $sap = $this->codex('cxs_210', 'arachis-oil', 'sap');
        $this->assertSame(['187', '196', 'mg KOH/g oil', 'pdf p.43 (App. II, Table 2)'], [$sap->min_value, $sap->max_value, $sap->unit, $sap->source_page]);

        $coconutIodine = $this->codex('cxs_210', 'coconut-oil', 'iodine');
        $this->assertSame(['6.3', '10.6'], [$coconutIodine->min_value, $coconutIodine->max_value]);

        $lard = $this->codex('cxs_211', 'lard', 'iodine');
        $this->assertSame(['55', '65', 'pdf p.51-52 (App. III, 2.5)'], [$lard->min_value, $lard->max_value, $lard->source_page]);
        $this->assertStringContainsString('assigned by position', (string) $lard->condition_note);
        $this->assertSame(['36', '47'], [$this->codex('cxs_211', 'premier-jus', 'iodine')->min_value, $this->codex('cxs_211', 'premier-jus', 'iodine')->max_value]);

        $density = $this->codex('cxs_210', 'palm-oil', 'density');
        $this->assertSame(['0.891', '0.899'], [$density->min_value, $density->max_value]);
        $this->assertStringContainsString('50', (string) $density->condition_note);
    }

    public function test_fatty_acid_bounds_nd_and_one_sided_cells(): void
    {
        $c12 = $this->codex('cxs_210', 'coconut-oil', 'fa:C12:0');
        $this->assertSame(['45.1', '50.3'], [$c12->min_value, $c12->max_value]);

        $nd = $this->codex('cxs_210', 'coconut-oil', 'fa:C6:0');
        $this->assertNull($nd->min_value);
        $this->assertSame('0.6', $nd->max_value);
        $this->assertSame('ND-0.6', $nd->raw_text);

        $pureNd = $this->codex('cxs_210', 'arachis-oil', 'fa:C6:0');
        $this->assertNull($pureNd->min_value);
        $this->assertSame('0.05', $pureNd->max_value, 'the table footnote defines ND as <= 0.05 %');

        $palmOleinIodine = $this->codex('cxs_210', 'palm-olein', 'iodine');
        $this->assertSame(['56', null], [$palmOleinIodine->min_value, $palmOleinIodine->max_value]);

        $tallow = $this->codex('cxs_211', 'tallow', 'fa:C18:1');
        $this->assertSame(['30', '45'], [$tallow->min_value, $tallow->max_value]);
        $this->assertSame('1.5', $this->codex('cxs_211', 'lard', 'fa:C18:3')->max_value);
        $this->assertSame('< 1.5', $this->codex('cxs_211', 'lard', 'fa:C18:3')->raw_text);
    }

    public function test_cells_that_cannot_be_read_with_certainty_keep_only_the_printed_text(): void
    {
        $typo = $this->codex('cxs_210', 'palm-olein', 'fa:C18:0');
        $this->assertSame([null, null, '3.5-.5.0'], [$typo->min_value, $typo->max_value, $typo->raw_text]);

        $ambiguous = $this->codex('cxs_210', 'rapeseed-oil', 'fa:C22:1');
        $this->assertSame([null, null, '> 2.0-60.0'], [$ambiguous->min_value, $ambiguous->max_value, $ambiguous->raw_text]);

        $this->assertNull($this->codex('cxs_211', 'tallow', 'fa:C22:1')->max_value);
        $this->assertSame(0, CodexOilValue::query()->where('property', 'fa:C6:0')->where('standard', 'cxs_211')->count(), 'C6:0-C12:0 are printed only as a group total');
    }

    public function test_reimporting_the_same_file_changes_nothing(): void
    {
        $this->assertSame(0, $this->artisan('etl:codex', ['--file' => base_path(self::FILE)])->run());
        $this->assertSame(492, CodexOilValue::query()->count());
        $this->assertSame(0, CodexOilValue::query()->whereNotNull('removed_at')->count());
    }

    public function test_real_shape_soap_records_are_compared_with_the_real_codex_rows(): void
    {
        $record = fn (string $key, array $attributes) => SoapOilRecord::factory()->create(['oil_key' => $key, 'name' => $key] + $attributes);
        // Numbers as the soapformulator.com data file carried them on 2026-12-08 (which cites the 2019 revision of CXS 210).
        $record('arachis-oil', ['iodine_min' => '77', 'iodine_max' => '107', 'sap_min' => '187', 'sap_max' => '196']);
        $record('palm-oil', ['sap_min' => '190', 'sap_max' => '209', 'iodine_min' => '50', 'iodine_max' => '55']);
        $record('lard', ['iodine_min' => '55', 'iodine_max' => '65']);
        $record('olive-oil', ['sap_min' => '184', 'sap_max' => '196']);

        $all = app(SoapCodexComparisonService::class)->compareAll();

        $this->assertSame(SoapCodexVerdict::Partial, $all['arachis-oil']['verdict'], 'soap 77-107 reaches below the 1999 draft 86-107');
        $this->assertSame(SoapCodexVerdict::Consistent, $all['palm-oil']['verdict']);
        $this->assertSame(SoapCodexVerdict::Consistent, $all['lard']['verdict']);
        $this->assertSame(SoapCodexVerdict::NoCodex, $all['olive-oil']['verdict'], 'olive oil is not in this document: never shown as agreeing');
    }

    public function test_the_codex_licence_entry_quotes_the_page_read_and_does_not_ship_the_data(): void
    {
        $licence = config('reference_data.licences.codex');

        $this->assertTrue($licence['verified']);
        $this->assertFalse($licence['ships_data']);
        $this->assertStringContainsString('non-commercial products or services', $licence['statement']);
        $this->assertStringContainsString('https://www.fao.org/contact-us/terms/en/', $licence['statement']);
        $this->assertSame('https://www.fao.org/4/X1736e/X1736e.pdf', $licence['url']);
        $this->assertSame(Confidence::L3Standard->value, $licence['confidence']);
    }
}
