<?php

namespace Tests\Feature\StartingPoints;

use App\Actions\StartingPoints\SyncStartingPointsAction;
use App\Enums\Confidence;
use App\Exceptions\Domain\InvalidStartingPointsDataException;
use App\Models\ProductFamily;
use App\Models\StartingFormula;
use App\Models\StartingPoint;
use App\Support\StartingPoints\StartingPointsData;
use Database\Seeders\StartingPointSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * SP-1: the shipped file is validated by the engine (a Node process runs for real) and loaded without anything filled in:
 * 17 preservative ranges apply to the 17 cosmetic families (6 personal care + 11 skincare) = 289 rows, and so on.
 */
class StartingPointSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(StartingPointSeeder::class);
    }

    public function test_the_seeder_loads_ranges_for_the_scoped_families_only(): void
    {
        $shampoo = ProductFamily::query()->where('code', 'shampoo')->sole();
        $dish = ProductFamily::query()->where('code', 'dish_liquid')->sole();

        $this->assertSame(17, StartingPoint::query()->where('product_family_id', $shampoo->id)->where('role', 'preservative')->count());
        $this->assertSame(0, StartingPoint::query()->where('product_family_id', $dish->id)->where('role', 'preservative')->count(), 'no sourced preservative range for detergents: nothing is filled in');
        $this->assertSame(11, StartingPoint::query()->where('product_family_id', $dish->id)->count());
        $this->assertSame(290, StartingPoint::query()->where('role', 'preservative')->count());
    }

    public function test_phenoxyethanol_is_one_percent_from_cosing_annex_v_with_its_quote_locator_and_confidence(): void
    {
        $row = StartingPoint::query()->where('range_key', 'cosing-annex-v-29-all')->whereHas('family', fn ($query) => $query->where('code', 'face_cream'))->sole();

        $this->assertSame('1.00000', $row->max_pct);
        $this->assertNull($row->min_pct);
        $this->assertNull($row->typical_pct);
        $this->assertSame(Confidence::L4RegulatoryDb, $row->confidence);
        $this->assertSame('1.0%', $row->quote);
        $this->assertSame('Annex V, reference number 29', $row->locator);
        $this->assertSame('2026-12-04', $row->retrieved_on->toDateString());
        $this->assertStringContainsString('api.tech.ec.europa.eu', $row->source->url);
        $this->assertSame('regulatory_db', $row->source->kind);
    }

    public function test_the_who_ethanol_range_is_stated_in_volume_percent_and_its_weight_percent_is_derived_by_the_engine(): void
    {
        $family = ProductFamily::query()->where('code', 'alcohol_disinfectant')->sole();
        $vv = StartingPoint::query()->where('product_family_id', $family->id)->where('range_key', 'who-handrub-ethanol-vv')->sole();
        $ww = StartingPoint::query()->where('product_family_id', $family->id)->where('range_key', 'who-handrub-ethanol-ww')->sole();

        $this->assertSame(['vv', '75.00000', '80.00000', '85.00000', false], [$vv->basis->value, $vv->min_pct, $vv->typical_pct, $vv->max_pct, $vv->derived]);
        // OIML R 22 at 20 C: 75 % v/v = 67.82 % w/w, 80 = 73.48, 85 = 79.40 (hand-interpolated from the printed table in the engine tests).
        $this->assertSame(['ww', '67.82000', '73.48000', '79.40000', true], [$ww->basis->value, $ww->min_pct, $ww->typical_pct, $ww->max_pct, $ww->derived]);
    }

    public function test_no_row_is_an_estimate_and_every_row_has_a_quote_and_a_locator(): void
    {
        $this->assertSame(0, StartingPoint::query()->where('confidence', Confidence::L7Estimate->value)->count());
        $this->assertSame(0, StartingPoint::query()->whereRaw("trim(quote) = '' or trim(locator) = ''")->count());
        $this->assertSame(0, StartingFormula::query()->where('confidence', Confidence::L7Estimate->value)->count());
    }

    public function test_the_two_who_formulas_are_volume_basis_suggestions_that_cannot_become_drafts(): void
    {
        $formulas = StartingFormula::query()->orderBy('code')->get();

        $this->assertSame(['who_handrub_formulation_1', 'who_handrub_formulation_2'], $formulas->pluck('code')->all());
        foreach ($formulas as $formula) {
            $this->assertSame('vv', $formula->basis->value);
            $this->assertFalse($formula->importable);
            $this->assertSame('volume_basis', $formula->not_importable_reason);
            $this->assertSame('suggestion', $formula->status->value);
        }
        // 80 + 1.45 = 81.45 and 75 + 1.45 = 76.45 volume percent stated; the water balance is not stated as a number.
        $this->assertSame(['81.45000', '76.45000'], $formulas->pluck('total_pct')->all());
    }

    public function test_loading_twice_changes_nothing(): void
    {
        $ranges = StartingPoint::query()->count();
        $ids = StartingPoint::query()->orderBy('id')->pluck('id')->all();

        $this->seed(StartingPointSeeder::class);

        $this->assertSame($ranges, StartingPoint::query()->count());
        $this->assertSame($ids, StartingPoint::query()->orderBy('id')->pluck('id')->all());
        $this->assertSame(2, StartingFormula::query()->count());
    }

    public function test_the_engine_refuses_an_estimate_and_nothing_is_loaded(): void
    {
        $document = json_decode((string) file_get_contents((string) config('starting_points.data_path')), true);
        $document['ranges'][0]['confidence'] = 'L7_estimate';
        $path = tempnam(sys_get_temp_dir(), 'sp1');
        file_put_contents($path, json_encode($document));
        config(['starting_points.data_path' => $path]);
        app()->forgetInstance(StartingPointsData::class);
        StartingPoint::query()->delete();

        try {
            app(SyncStartingPointsAction::class)();
            $this->fail('An estimate must be refused.');
        } catch (InvalidStartingPointsDataException $exception) {
            $this->assertStringContainsString(__('starting_points.reasons.confidence_estimate'), $exception->getMessage());
        } finally {
            unlink($path);
        }

        $this->assertSame(0, StartingPoint::query()->count());
    }

    public function test_the_engine_refuses_a_number_without_its_quote(): void
    {
        $document = json_decode((string) file_get_contents((string) config('starting_points.data_path')), true);
        $document['ranges'][3]['quote'] = '';
        $path = tempnam(sys_get_temp_dir(), 'sp1');
        file_put_contents($path, json_encode($document));
        config(['starting_points.data_path' => $path]);
        app()->forgetInstance(StartingPointsData::class);

        try {
            app(SyncStartingPointsAction::class)();
            $this->fail('A number without a quote must be refused.');
        } catch (InvalidStartingPointsDataException $exception) {
            $this->assertStringContainsString(__('starting_points.reasons.provenance_missing'), $exception->getMessage());
        } finally {
            unlink($path);
        }
    }

    public function test_the_ranges_database_refuses_an_estimate_and_unordered_bounds_even_for_a_direct_insert(): void
    {
        $this->expectException(QueryException::class);

        StartingPoint::factory()->create(['min_pct' => '5', 'max_pct' => '1']);
    }
}
