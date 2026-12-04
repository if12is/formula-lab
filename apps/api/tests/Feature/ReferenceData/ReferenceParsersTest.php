<?php

namespace Tests\Feature\ReferenceData;

use App\Enums\ReferenceData\CosingAnnex;
use App\Enums\ReferenceData\IfraLimitKind;
use App\Exceptions\Domain\ReferenceDataFormatException;
use App\Support\ReferenceData\CasNumbers;
use App\Support\ReferenceData\CosingCsvParser;
use App\Support\ReferenceData\DecimalText;
use App\Support\ReferenceData\IfraGuidanceParser;
use App\Support\ReferenceData\IfraOverviewParser;
use App\Support\ReferenceData\XlsxSheetReader;
use Tests\Concerns\BuildsReferenceFixtures;
use Tests\TestCase;

/** The deterministic parsers of E-01, E-07 and E-13, on invented SYNTHETIC fixtures (never real data). Every expected value below is worked out by hand. */
class ReferenceParsersTest extends TestCase
{
    use BuildsReferenceFixtures;

    public function test_a_spreadsheet_double_is_read_back_at_fifteen_significant_digits(): void
    {
        // Excel stores 2.2 as 2.2000000000000002 and 1.6e-4 as 1.6000000000000001E-4: both are 15 digits of the number and then noise.
        $this->assertSame('2.2', DecimalText::normalise('2.2000000000000002'));
        $this->assertSame('0.00016', DecimalText::normalise('1.6000000000000001E-4'));
        $this->assertSame('4.4', DecimalText::normalise('4.4000000000000004'));
        $this->assertSame('0.033', DecimalText::normalise('3.3000000000000002E-2'));
    }

    public function test_decimal_text_handles_commas_zero_integers_carries_and_refuses_words(): void
    {
        $this->assertSame('0.1', DecimalText::normalise('0,10'));
        $this->assertSame('0', DecimalText::normalise('0'));
        $this->assertSame('0', DecimalText::normalise('0.0'));
        $this->assertSame('100', DecimalText::normalise('100'));
        $this->assertSame('100', DecimalText::normalise('1E2'));
        // 0.9999999999999999 has 16 nines: rounded to 15 digits the carry runs through all of them and gives exactly 1.
        $this->assertSame('1', DecimalText::normalise('0.9999999999999999'));
        $this->assertNull(DecimalText::normalise('No restriction'));
        $this->assertNull(DecimalText::normalise('0.0015 (5-MOP)'));
        $this->assertNull(DecimalText::normalise('-1'));
        $this->assertNull(DecimalText::normalise(''));
    }

    public function test_cas_numbers_are_split_deduplicated_and_checked(): void
    {
        // 1863-63-4: 3+12+9+24+40+6 = 94 -> 4. 2090-05-3: 5+0+0+36+0+12 = 53 -> 3. 582-25-2: 5+4+6+32+25 = 72 -> 2.
        $read = CasNumbers::read('1863-63-4 /2090-05-3 / 582-25-2 / 1863-63-4');
        $this->assertSame(['1863-63-4', '2090-05-3', '582-25-2'], $read['numbers']);
        $this->assertSame([], $read['invalid_checksums']);
        // 7732-18-5 (water): 8+2+6+12+35+42 = 105 -> 5. The same number ending in 4 does not hold.
        $this->assertTrue(CasNumbers::checksumHolds('7732-18-5'));
        $this->assertSame(['7732-18-4'], CasNumbers::read('7732-18-4')['invalid_checksums']);
        $this->assertSame([], CasNumbers::read('-')['numbers']);
        $this->assertSame([], CasNumbers::read(null)['numbers']);
    }

    public function test_the_xlsx_reader_gives_column_indexes_shared_and_inline_strings_and_raw_numbers(): void
    {
        $this->assertSame(0, XlsxSheetReader::columnIndex('A4'));
        $this->assertSame(25, XlsxSheetReader::columnIndex('Z1'));
        $this->assertSame(26, XlsxSheetReader::columnIndex('AA1'));
        $this->assertSame(36, XlsxSheetReader::columnIndex('AK12'));

        $shared = (new XlsxSheetReader)->rows($this->buildIfraOverview(1));
        $inline = (new XlsxSheetReader)->rows($this->buildIfraOverview(2));

        $this->assertSame('Key', $shared[1][0]);
        $this->assertSame('IFRA_STD_901', $shared[2][0]);
        $this->assertSame('51', $shared[2][1]);
        $this->assertSame('2.2000000000000002', $shared[2][22]);
        $this->assertSame('Key', $inline[1][0]);
        $this->assertSame("50-00-0\n7732-18-5", $inline[2][7]);
    }

    public function test_a_file_that_is_not_an_archive_is_refused(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'notzip');
        file_put_contents($path, 'plain text');

        $this->assertThrowsException(ReferenceDataFormatException::class, fn () => (new XlsxSheetReader)->rows($path));
    }

    public function test_the_cosing_parser_reads_the_version_columns_and_multi_line_cells(): void
    {
        $parse = (new CosingCsvParser)->parse($this->fixtureText('cosing-annex-iii-synthetic-v1.csv'), CosingAnnex::III, 'fixture.csv');

        $this->assertSame('Last update: 02/02/2030', $parse->documentVersion);
        $this->assertCount(5, $parse->rows);

        $alpha = $parse->rows[0]['fields'];
        $this->assertSame('1', $alpha['ref_number']);
        $this->assertSame('SYNTHETIC ALPHA', $alpha['inci_name']);
        $this->assertSame(['50-00-0'], $alpha['cas_numbers']);
        $this->assertSame('0.5', $alpha['max_percent']);
        $this->assertSame('2029-03-01', $alpha['updated_on']);

        $beta = $parse->rows[1]['fields'];
        $this->assertSame(['7732-18-5', '1863-63-4'], $beta['cas_numbers']);
        $this->assertNull($beta['max_percent']);
        $this->assertSame("(a) 2%\n(b) 5%", $beta['max_concentration_raw']);
        $this->assertSame("Line one of the conditions\nLine two of the conditions", $beta['conditions']);
        $this->assertSame('Opinion A,Opinion B', $beta['sccs_opinions']);
    }

    public function test_a_percentage_is_a_number_only_when_it_is_exactly_a_plain_percentage(): void
    {
        $rows = (new CosingCsvParser)->parse($this->fixtureText('cosing-annex-iii-synthetic-v1.csv'), CosingAnnex::III, 'fixture.csv')->rows;

        $this->assertSame('0.5', $rows[0]['fields']['max_percent']);
        $this->assertNull($rows[1]['fields']['max_percent']);
        $this->assertNull($rows[2]['fields']['max_concentration_raw']);
        $this->assertNull($rows[2]['fields']['max_percent']);
        $this->assertSame('0.3', $rows[3]['fields']['max_percent'], '"0,3 %" is a plain percentage with a comma decimal');
        $this->assertSame('1.2', $rows[4]['fields']['max_percent']);
    }

    public function test_the_cosing_parser_reports_its_gaps_and_keeps_rows_with_the_same_reference_number_apart(): void
    {
        $parse = (new CosingCsvParser)->parse($this->fixtureText('cosing-annex-iii-synthetic-v1.csv'), CosingAnnex::III, 'fixture.csv');

        $this->assertSame(1, $parse->gaps['without_cas']);
        $this->assertSame(['III 4 7732-18-4'], $parse->gaps['invalid_cas_checksum']);
        $this->assertSame(1, $parse->gaps['concentration_kept_as_text']);
        $this->assertSame([], $parse->gaps['duplicate_identity']);
        $this->assertSame(5, count(array_unique(array_column($parse->rows, 'key'))));
        $this->assertSame('4', explode(':', $parse->rows[3]['key'])[0]);
        $this->assertSame('4', explode(':', $parse->rows[4]['key'])[0]);
        $this->assertNotSame($parse->rows[3]['key'], $parse->rows[4]['key']);
    }

    public function test_the_same_file_gives_the_same_rows_hashes_and_keys(): void
    {
        $first = (new CosingCsvParser)->parse($this->fixtureText('cosing-annex-iii-synthetic-v1.csv'), CosingAnnex::III, 'a.csv');
        $second = (new CosingCsvParser)->parse($this->fixtureText('cosing-annex-iii-synthetic-v1.csv'), CosingAnnex::III, 'b.csv');

        $this->assertSame($first->rows, $second->rows);
    }

    public function test_the_cosing_parser_finds_columns_by_header_text_when_the_order_changes(): void
    {
        $csv = "\"Last update: 01/01/2030\"\n\"Chemical name / INN\",\"Reference Number\",\"CAS Number\"\n\"Synthetic reordered\",7,64-17-5\n";
        $parse = (new CosingCsvParser)->parse($csv, CosingAnnex::II, 'reordered.csv');

        $this->assertSame('7', $parse->rows[0]['fields']['ref_number']);
        $this->assertSame('Synthetic reordered', $parse->rows[0]['fields']['chemical_name']);
        $this->assertSame(['64-17-5'], $parse->rows[0]['fields']['cas_numbers']);
    }

    public function test_a_malformed_row_is_skipped_and_named_and_a_file_without_the_header_is_refused(): void
    {
        $csv = "\"Reference Number\",\"Chemical name / INN\",\"CAS Number\"\n1,\"Synthetic ok\",64-17-5\n2,\"Synthetic short row\"\n";
        $parse = (new CosingCsvParser)->parse($csv, CosingAnnex::II, 'short.csv');

        $this->assertCount(1, $parse->rows);
        $this->assertSame([3], $parse->gaps['malformed_rows']);

        $this->assertThrowsException(ReferenceDataFormatException::class, fn () => (new CosingCsvParser)->parse("<html>error page</html>\n", CosingAnnex::II, 'bad.csv'));
        $this->assertThrowsException(ReferenceDataFormatException::class, fn () => (new CosingCsvParser)->parse("\"Reference Number\",\"Chemical name / INN\"\n", CosingAnnex::II, 'empty.csv'));
    }

    public function test_an_ifra_category_cell_is_classified_and_only_a_plain_decimal_becomes_a_number(): void
    {
        $parser = new IfraOverviewParser;

        $this->assertSame(['kind' => 'limit', 'limit_percent' => '2.2', 'raw_text' => null], $parser->classify('2.2000000000000002'));
        $this->assertSame(['kind' => 'limit', 'limit_percent' => '0.1', 'raw_text' => null], $parser->classify('0,10'));
        $this->assertSame(['kind' => 'limit', 'limit_percent' => '0', 'raw_text' => null], $parser->classify('0'));
        $this->assertSame(IfraLimitKind::NoRestriction->value, $parser->classify('No Restriction')['kind']);
        $this->assertSame(IfraLimitKind::NoRestriction->value, $parser->classify('No restriction')['kind']);
        $this->assertSame(IfraLimitKind::SeeNotebox->value, $parser->classify('See Notebox ')['kind']);
        $this->assertSame(['kind' => 'prohibited', 'limit_percent' => null, 'raw_text' => '0.0 (Prohibited)'], $parser->classify('0.0 (Prohibited)'));
        $this->assertSame(['kind' => 'qualified', 'limit_percent' => null, 'raw_text' => '0.0015 (5-MOP)'], $parser->classify('0.0015 (5-MOP)'));
        $this->assertSame(IfraLimitKind::NotStated->value, $parser->classify(null)['kind']);
        $this->assertSame(IfraLimitKind::NotStated->value, $parser->classify('  ')['kind']);
    }

    public function test_the_ifra_overview_parser_reads_standards_limits_types_and_gaps(): void
    {
        $rows = (new XlsxSheetReader)->rows($this->buildIfraOverview(1));
        $parse = (new IfraOverviewParser)->parse($rows, 'overview.xlsx', '51st Amendment');

        $this->assertSame('51st Amendment', $parse->documentVersion);
        $this->assertSame(['IFRA_STD_901', 'IFRA_STD_902', 'IFRA_STD_903'], array_column($parse->rows, 'key'));

        $one = $parse->rows[0]['fields'];
        $this->assertSame(['50-00-0', '7732-18-5'], $one['cas_numbers']);
        $this->assertSame(['restriction'], $one['types']);
        $this->assertSame('51', $one['amendment']);
        $this->assertSame('0.00016', $one['limits']['1']['limit_percent']);
        $this->assertSame('see_notebox', $one['limits']['2']['kind']);
        $this->assertSame('2.2', $one['limits']['4']['limit_percent']);
        $this->assertSame('0.1', $one['limits']['6']['limit_percent']);
        $this->assertSame('4.4', $one['limits']['10B']['limit_percent']);
        $this->assertSame('no_restriction', $one['limits']['12']['kind']);

        $prohibited = $parse->rows[1]['fields'];
        $this->assertSame(['prohibition'], $prohibited['types']);
        $this->assertSame('not_stated', $prohibited['limits']['4']['kind']);

        $mixed = $parse->rows[2]['fields'];
        $this->assertSame(['restriction', 'specification'], $mixed['types']);
        $this->assertSame('qualified', $mixed['limits']['1']['kind']);
        $this->assertSame('prohibited', $mixed['limits']['2']['kind']);
        $this->assertSame('0', $mixed['limits']['3']['limit_percent']);
        $this->assertSame('100', $mixed['limits']['4']['limit_percent']);

        $this->assertSame(1, $parse->gaps['notebox_cells']);
        $this->assertSame(['IFRA_STD_903'], $parse->gaps['no_cas']);
    }

    public function test_an_overview_without_the_key_column_or_rows_is_refused(): void
    {
        $this->assertThrowsException(ReferenceDataFormatException::class, fn () => (new IfraOverviewParser)->parse([[0 => 'nothing']], 'x.xlsx', '51'));
        $this->assertThrowsException(ReferenceDataFormatException::class, fn () => (new IfraOverviewParser)->parse([[0 => 'Key', 1 => 'Name of the IFRA Standard']], 'x.xlsx', '51'));
    }

    public function test_the_guidance_parser_reads_group_wording_and_wrapped_product_types(): void
    {
        $parse = (new IfraGuidanceParser)->parse($this->fixtureText('ifra-guidance-layout-synthetic.txt'), $this->fixtureText('ifra-guidance-raw-synthetic.txt'), 'guidance.pdf');

        $this->assertSame(['1', '5A', '5B', '9', '12'], array_column($parse->categories, 'code'));
        $this->assertSame('Synthetic wording for the palm group', $parse->categories[1]['description']);
        $this->assertSame('Synthetic wording for the palm group', $parse->categories[2]['description']);
        $this->assertSame('5', $parse->categories[2]['group_code']);

        $byType = array_column($parse->productTypes, 'category_code', 'product_type');
        $this->assertSame([
            'Synthetic body cream' => '5A',
            'Synthetic candle of all types (including encased)' => '12',
            'Synthetic face cream with a second wrapped line' => '5B',
            'Synthetic lip product' => '1',
            'Synthetic soap' => '9',
        ], $byType);
        $this->assertSame([], $parse->gaps['groups_without_wording']);
    }

    public function test_a_guidance_without_the_table_is_refused(): void
    {
        $this->assertThrowsException(ReferenceDataFormatException::class, fn () => (new IfraGuidanceParser)->parse('layout', 'raw', 'g.pdf'));
    }
}
