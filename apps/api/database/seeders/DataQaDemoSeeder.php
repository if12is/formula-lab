<?php

namespace Database\Seeders;

use App\Enums\Confidence;
use App\Models\MaterialComposition;
use App\Models\PropertyValue;
use App\Models\Source;
use App\Models\TradeMaterial;
use Illuminate\Database\Seeder;

/**
 * Demo data for the data cleaning screen (P-06): three materials, each with one conflict the engine's checks find. TEST-FIXTURE figures only (a SAP of 205
 * against a stored range of 188 to 198, an active matter of 120 %, components declared complete that add to 90 %): they exist to exercise the screen, not to describe a real material.
 * Idempotent.
 */
class DataQaDemoSeeder extends Seeder
{
    private const OIL = 'Zz QA Oil';

    public function run(): void
    {
        if (TradeMaterial::query()->where('trade_name', self::OIL)->exists()) {
            return;
        }

        $source = Source::factory()->create(['title' => 'Demo data-quality sheet']);

        $oil = $this->material(self::OIL);
        $this->property($oil, 'sap_range', $source, ['value' => null, 'min' => '188', 'max' => '198', 'unit' => 'mgKOH/g', 'confidence' => Confidence::L5Reference]);
        $this->property($oil, 'sap', $source, ['value' => '205', 'unit' => 'mgKOH/g']);

        $this->property($this->material('Zz QA Active'), 'active_matter', $source, ['value' => '120', 'unit' => '%w/w']);

        $blend = $this->material('Zz QA Blend');
        $blend->update(['composition_complete' => true]);
        MaterialComposition::factory()->create(['trade_material_id' => $blend->id, 'pct_ww' => '60']);
        MaterialComposition::factory()->create(['trade_material_id' => $blend->id, 'pct_ww' => '30']);
    }

    private function material(string $name): TradeMaterial
    {
        return TradeMaterial::factory()->active()->create(['trade_name' => $name]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function property(TradeMaterial $material, string $property, Source $source, array $attributes): PropertyValue
    {
        return PropertyValue::factory()->create([
            'entity_type' => 'trade_material', 'entity_id' => $material->id, 'tenant_id' => $material->tenant_id, 'property' => $property,
            'source_id' => $source->id, 'confidence' => Confidence::L2SupplierTds, ...$attributes,
        ]);
    }
}
