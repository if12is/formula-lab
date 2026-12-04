<?php

namespace Tests\Concerns;

use App\Enums\Confidence;
use App\Models\MaterialComposition;
use App\Models\Price;
use App\Models\PropertyValue;
use App\Models\Source;
use App\Models\TradeMaterial;

/** Fixtures for the data cleaning assistant (P-06): TEST figures only (a SAP and its range, percentages, components), never a real specification. */
trait BuildsDataQaFixtures
{
    protected function qaMaterial(string $name = 'Test coconut oil'): TradeMaterial
    {
        return TradeMaterial::factory()->active()->create(['trade_name' => $name]);
    }

    /** @param  array<string, mixed>  $attributes */
    protected function qaProperty(TradeMaterial $material, string $property, array $attributes = []): PropertyValue
    {
        return PropertyValue::factory()->create([
            'entity_type' => 'trade_material',
            'entity_id' => $material->getKey(),
            'tenant_id' => $material->tenant_id,
            'property' => $property,
            'source_id' => Source::factory()->create(['title' => "Source of {$property}"]),
            'confidence' => Confidence::L2SupplierTds,
            ...$attributes,
        ]);
    }

    /** A SAP of 205 against a stored range of 188 to 198 (mgKOH/g): outside, by hand. */
    protected function qaSapOutsideRange(TradeMaterial $material): PropertyValue
    {
        $this->qaProperty($material, 'sap_range', ['value' => null, 'min' => '188', 'max' => '198', 'unit' => 'mgKOH/g', 'confidence' => Confidence::L5Reference]);

        return $this->qaProperty($material, 'sap', ['value' => '205', 'unit' => 'mgKOH/g']);
    }

    protected function qaComponent(TradeMaterial $material, string $pct): MaterialComposition
    {
        return MaterialComposition::factory()->create(['trade_material_id' => $material->getKey(), 'pct_ww' => $pct]);
    }

    protected function qaPrice(TradeMaterial $material, string $amount): Price
    {
        return Price::factory()->create(['trade_material_id' => $material->getKey(), 'amount' => $amount]);
    }
}
