<?php

namespace Tests\Feature\DataQa;

use App\Enums\DataQa\DataQaCheck;
use App\Models\DataQaFinding;
use App\Models\PropertyValue;
use App\Models\SanadProduct;
use App\Models\SanadPurchaseLine;
use App\Models\TradeMaterial;
use App\Services\DataQa\DataQaDetectionService;
use App\Services\DataQa\DataQaScanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsDataQaFixtures;
use Tests\TestCase;

/** P-06: the engine's checks run over what is stored (a Node process runs for real); the scan writes the derived findings and nothing else. */
class DataQaDetectionTest extends TestCase
{
    use BuildsDataQaFixtures, RefreshDatabase;

    /** @return list<string> */
    private function checksOf(?object $material = null): array
    {
        $detection = app(DataQaDetectionService::class);

        return array_column($detection->detect($detection->scope($material))['findings'], 'check');
    }

    public function test_a_sap_outside_its_stored_range_is_an_error_that_proposes_removing_that_value(): void
    {
        $material = $this->qaMaterial();
        $sap = $this->qaSapOutsideRange($material);

        $report = app(DataQaDetectionService::class)->detect(collect([$material]));

        $this->assertCount(1, $report['findings']);
        $finding = $report['findings'][0];
        $this->assertSame('sap_outside_range', $finding['check']);
        $this->assertSame('error', $finding['severity']);
        $this->assertSame(['value' => '205', 'unit' => 'mgKOH/g', 'rangeMin' => '188', 'rangeMax' => '198', 'rangeUnit' => 'mgKOH/g', 'side' => 'above'], $finding['facts']);
        $this->assertSame(['kind' => 'remove_property_value', 'propertyValueId' => $sap->getKey()], $finding['fix']);
    }

    public function test_a_sap_with_no_stored_range_is_range_unknown_information_not_a_violation(): void
    {
        $material = $this->qaMaterial();
        $this->qaProperty($material, 'sap', ['value' => '999', 'unit' => 'mgKOH/g']);

        $report = app(DataQaDetectionService::class)->detect(collect([$material]));

        $this->assertSame(['sap_range_unknown'], array_column($report['findings'], 'check'));
        $this->assertSame('info', $report['findings'][0]['severity']);
        $this->assertNull($report['findings'][0]['fix']);
    }

    public function test_an_illogical_active_matter_and_an_over_full_composition_are_found(): void
    {
        $material = $this->qaMaterial();
        $this->qaProperty($material, 'active_matter', ['value' => '105', 'unit' => '%w/w']);
        $this->qaComponent($material, '60.5');
        $this->qaComponent($material, '40');

        $this->assertEqualsCanonicalizing(['percent_out_of_bounds', 'composition_over_100'], $this->checksOf($material));
    }

    public function test_a_complete_composition_that_does_not_add_to_100_proposes_marking_it_incomplete(): void
    {
        $material = $this->qaMaterial();
        $material->update(['composition_complete' => true]);
        $this->qaComponent($material, '70');
        $this->qaComponent($material, '29.9');

        $finding = app(DataQaDetectionService::class)->detect(collect([$material->fresh()]))['findings'][0];

        $this->assertSame('composition_complete_not_100', $finding['check']);
        $this->assertSame('99.9', $finding['facts']['sum']);
        $this->assertSame(['kind' => 'mark_composition_incomplete'], $finding['fix']);
    }

    public function test_clean_data_gives_no_finding(): void
    {
        $material = $this->qaMaterial();
        $this->qaProperty($material, 'active_matter', ['value' => '70', 'unit' => '%w/w']);
        $this->qaComponent($material, '70');
        $this->qaComponent($material, '30');
        $material->update(['composition_complete' => true]);

        $this->assertSame([], $this->checksOf($material->fresh()));
    }

    public function test_the_unit_slip_check_is_skipped_and_says_so_until_the_owner_sets_a_tolerance(): void
    {
        $material = $this->qaMaterial();
        $this->qaPrice($material, '50000');

        $report = app(DataQaDetectionService::class)->detect(collect([$material]));

        $this->assertSame([], $report['findings']);
        $this->assertNull(config('data_qa.unit_slip_tolerance_pct'));
    }

    public function test_a_scan_writes_findings_idempotently_and_marks_the_ones_the_data_no_longer_shows_as_resolved(): void
    {
        $material = $this->qaMaterial();
        $sap = $this->qaSapOutsideRange($material);
        $scan = app(DataQaScanService::class);

        $first = $scan->scan();
        $second = $scan->scan();

        $this->assertSame(['detected' => 1, 'new' => 1, 'resolved' => 0], array_intersect_key($first, array_flip(['detected', 'new', 'resolved'])));
        $this->assertSame(['detected' => 1, 'new' => 0, 'resolved' => 0], array_intersect_key($second, array_flip(['detected', 'new', 'resolved'])));
        $this->assertSame(1, DataQaFinding::query()->count());

        PropertyValue::query()->whereKey($sap->getKey())->update(['value' => '190']);
        $third = $scan->scan();

        $this->assertSame(['detected' => 0, 'new' => 0, 'resolved' => 1], array_intersect_key($third, array_flip(['detected', 'new', 'resolved'])));
        $this->assertNotNull(DataQaFinding::query()->firstOrFail()->resolved_at);
        $this->assertSame(DataQaCheck::SapOutsideRange->value, DataQaFinding::query()->firstOrFail()->check);
    }

    public function test_a_scan_changes_no_material_data(): void
    {
        $material = $this->qaMaterial();
        $this->qaSapOutsideRange($material);
        $before = PropertyValue::query()->count();

        app(DataQaScanService::class)->scan();

        $this->assertSame($before, PropertyValue::query()->count());
    }

    /** One received purchase line of the material, in the unit given (a unit the product does not declare has no conversion). */
    private function purchase(TradeMaterial $material, string $uom, string $quantity, string $unitCost): void
    {
        $product = SanadProduct::factory()->create(['uom' => 'كجم', 'units' => []]);
        $material->update(['sanad_product_uuid' => $product->uuid]);
        SanadPurchaseLine::factory()->create([
            'tenant_id' => $product->tenant_id, 'sanad_product_uuid' => $product->uuid, 'purchase_date' => '2026-11-10', 'purchase_status' => 'received',
            'purchase_uom' => $uom, 'quantity' => $quantity, 'base_quantity' => $quantity, 'received_quantity' => $quantity, 'unit_cost' => $unitCost, 'discount_amount' => '0.00',
        ]);
    }

    public function test_a_purchase_unit_with_no_conversion_factor_is_a_finding_from_the_engines_own_verdict(): void
    {
        $material = $this->qaMaterial();
        $this->purchase($material, 'جركن 25 كجم', '2', '400');

        $finding = app(DataQaDetectionService::class)->detect(collect([$material->fresh()]))['findings'][0];

        $this->assertSame('price_unit_conversion_missing', $finding['check']);
        $this->assertSame('1', $finding['facts']['lines']);
        $this->assertNull($finding['fix']);
    }

    public function test_a_quote_a_thousand_times_the_purchase_price_is_a_unit_slip_once_the_owner_sets_a_tolerance(): void
    {
        config(['data_qa.unit_slip_tolerance_pct' => '5']);
        $material = $this->qaMaterial();
        $price = $this->qaPrice($material, '50000');
        // 2 kg at 100 EGP/kg: 50000 / 100 = 500, not 1000, so no slip; then a purchase at 50 EGP/kg: 50000 / 50 = 1000, a slip.
        $this->purchase($material, 'كجم', '2', '100');
        $this->assertSame([], $this->checksOf($material->fresh()));

        $other = $this->qaMaterial('Other oil');
        $otherPrice = $this->qaPrice($other, '50000');
        $this->purchase($other, 'كجم', '2', '50');
        $finding = app(DataQaDetectionService::class)->detect(collect([$other->fresh()]))['findings'][0];

        $this->assertSame('price_unit_slip', $finding['check']);
        $this->assertSame(['kind' => 'remove_price', 'priceId' => $otherPrice->getKey()], $finding['fix']);
        $this->assertNotSame($price->getKey(), $otherPrice->getKey());
    }
}
