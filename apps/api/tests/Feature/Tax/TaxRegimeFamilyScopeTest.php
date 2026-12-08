<?php

namespace Tests\Feature\Tax;

use App\Exceptions\Domain\InvalidTaxSettingException;
use App\Models\Formula;
use App\Models\ProductFamily;
use App\Models\Source;
use App\Models\TaxRegime;
use App\Services\Tax\TaxRegimeService;
use Database\Seeders\ProductFamilySeeder;
use Database\Seeders\TaxRegimeSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** I-04: dated tax regimes per product family, the date the caller passes decides the rate, a gap is missing, schedule tax stays null. */
class TaxRegimeFamilyScopeTest extends TestCase
{
    use RefreshDatabase;

    private ProductFamily $family;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ProductFamilySeeder::class);
        $this->seed(TaxRegimeSeeder::class);
        $this->family = ProductFamily::query()->where('code', 'shampoo')->firstOrFail();
    }

    public function test_the_seeded_vat_is_general_self_reviewed_and_never_signed(): void
    {
        $fourteen = TaxRegime::query()->where('rate_pct', '14')->sole();

        $this->assertNull($fourteen->product_family_id);
        $this->assertSame('self_reviewed', $fourteen->verification);
        $this->assertSame('owner_decision', $fourteen->source->kind);
        $this->assertNotSame('verified', $fourteen->verification);
    }

    public function test_a_regime_seeded_pending_moves_to_self_reviewed_and_a_verified_one_is_kept(): void
    {
        TaxRegime::query()->where('rate_pct', '14')->update(['verification' => 'pending']);
        TaxRegime::query()->where('rate_pct', '0')->update(['verification' => 'verified']);

        $this->seed(TaxRegimeSeeder::class);

        $this->assertSame('self_reviewed', TaxRegime::query()->where('rate_pct', '14')->value('verification'));
        $this->assertSame('verified', TaxRegime::query()->where('rate_pct', '0')->value('verification'));
    }

    public function test_the_family_rows_override_the_general_row_of_the_same_rate_only_for_that_family(): void
    {
        TaxRegime::factory()->create(['product_family_id' => $this->family->id, 'rate_pct' => '14', 'valid_from' => '2027-01-01', 'verification' => 'self_reviewed']);
        $service = app(TaxRegimeService::class);

        $own = $service->regimes($this->family->id)->where('rate_pct', '14')->values();
        $this->assertCount(1, $own);
        $this->assertSame($this->family->id, $own[0]->product_family_id);
        $this->assertSame('2027-01-01', $own[0]->valid_from->toDateString());

        $other = ProductFamily::query()->where('code', 'dish_liquid')->firstOrFail();
        $general = $service->regimes($other->id)->where('rate_pct', '14')->values();
        $this->assertCount(1, $general);
        $this->assertNull($general[0]->product_family_id);
        $this->assertSame('2026-11-21', $general[0]->valid_from->toDateString());
    }

    public function test_the_date_passed_in_decides_which_dated_row_the_engine_gets(): void
    {
        TaxRegime::query()->where('rate_pct', '14')->update(['valid_to' => '2027-06-30']);
        TaxRegime::factory()->create(['rate_pct' => '14', 'valid_from' => '2027-07-01', 'source_id' => Source::query()->value('id')]);
        $formula = Formula::factory()->create(['product_family_id' => $this->family->id, 'tax_mode' => 'rate', 'tax_rate_pct' => '14']);
        $service = app(TaxRegimeService::class);

        $before = $service->engineTax($formula, '2027-06-30');
        $after = $service->engineTax($formula, '2027-07-01');

        $this->assertSame('2027-06-30', $before['asOf']);
        $this->assertSame('2027-07-01', $after['asOf']);
        $this->assertSame(['2026-11-21', '2027-07-01'], collect($before['regimes'])->where('ratePct', '14')->pluck('validFrom')->sort()->values()->all());
    }

    public function test_a_family_without_any_regime_of_the_chosen_rate_stops_the_sanad_rate(): void
    {
        TaxRegime::query()->where('rate_pct', '14')->delete();
        $formula = Formula::factory()->create(['product_family_id' => $this->family->id, 'tax_mode' => 'rate', 'tax_rate_pct' => '14']);

        $this->expectException(InvalidTaxSettingException::class);
        app(TaxRegimeService::class)->sanadTaxRate($formula);
    }

    public function test_the_database_allows_one_row_of_a_rate_per_family_and_one_general_row(): void
    {
        TaxRegime::factory()->create(['product_family_id' => $this->family->id, 'rate_pct' => '14', 'valid_from' => '2026-11-21']);
        TaxRegime::factory()->create(['product_family_id' => ProductFamily::query()->where('code', 'dish_liquid')->value('id'), 'rate_pct' => '14', 'valid_from' => '2026-11-21']);

        $this->assertSame(3, TaxRegime::query()->where('rate_pct', '14')->count());
    }

    public function test_the_database_refuses_a_second_row_of_one_rate_start_and_family(): void
    {
        TaxRegime::factory()->create(['product_family_id' => $this->family->id, 'rate_pct' => '14', 'valid_from' => '2026-11-21']);

        $this->assertThrowsException(QueryException::class, fn () => TaxRegime::factory()->create(['product_family_id' => $this->family->id, 'rate_pct' => '14', 'valid_from' => '2026-11-21']));
    }

    public function test_the_database_refuses_a_second_general_row_of_one_rate_and_start(): void
    {
        $this->assertThrowsException(QueryException::class, fn () => TaxRegime::factory()->create(['product_family_id' => null, 'rate_pct' => '14', 'valid_from' => '2026-11-21']));
    }

    public function test_the_schedule_tax_holds_no_rate_and_the_family_page_says_so(): void
    {
        $this->assertNull(config('tax.schedule_tax.rate_pct'));
        $this->assertSame(['ratePct' => null, 'decided' => false], app(TaxRegimeService::class)->scheduleTax());

        $this->get(route('families.show', 'shampoo'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('family.schedule_tax', ['ratePct' => null, 'decided' => false])
            ->where('family.vat.0.rate_pct', '0')
            ->where('family.vat.1.rate_pct', '14')
            ->where('family.vat.1.verification', 'self_reviewed')
            ->where('family.vat.1.general', true));
    }
}
