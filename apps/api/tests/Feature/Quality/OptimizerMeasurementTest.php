<?php

namespace Tests\Feature\Quality;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Enums\ProductTier;
use App\Enums\Quality\MeasurementKind;
use App\Models\Formula;
use App\Models\FormulaVersion;
use App\Models\PerformanceMeasurement;
use App\Models\TierProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTierMaterials;
use Tests\TestCase;

/**
 * W-03: the cost per kg before and after saving an optimized draft, both from the engine's cost report. Same hand case as OptimizedVersionTest:
 * 80 % water at 1 + 20 % surfactant at 100 EGP/kg = 20.8 EGP/kg after. The first draft has no version to start from.
 */
class OptimizerMeasurementTest extends TestCase
{
    use BuildsTierMaterials, RefreshDatabase;

    private Formula $formula;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tierMaterials();
        $this->formula = Formula::factory()->create(['tenant_id' => app(EnsureDefaultTenantAction::class)()->getKey(), 'product_type' => 'shampoo', 'tier' => ProductTier::Economy]);
        TierProfile::factory()->create([
            'tenant_id' => $this->formula->tenant_id, 'product_type' => 'shampoo', 'tier' => ProductTier::Economy, 'source_id' => $this->source->id,
            'profile' => ['targetRetailPrice' => ['per' => 'kg', 'value' => null], 'constraints' => [
                'totalActiveMinPct' => '10', 'totalActiveMaxPct' => null, 'maxCostEGPperKg' => null,
                'functionBounds' => [], 'requiredMaterials' => [], 'forbiddenMaterials' => [], 'materialBounds' => [], 'measuredRequirements' => [],
            ]],
        ]);
    }

    private function save(): array
    {
        $number = $this->postJson('/tiers/versions', ['formula_id' => $this->formula->id, 'tier' => 'economy', 'qs_material_id' => $this->water->id])->assertCreated()->json('number');

        return ['id' => FormulaVersion::query()->where('formula_id', $this->formula->id)->where('version', $number)->firstOrFail()->id];
    }

    private function figure(string $versionId, MeasurementKind $kind): ?PerformanceMeasurement
    {
        return PerformanceMeasurement::query()->where('formula_version_id', $versionId)->where('kind', $kind)->first();
    }

    public function test_the_first_draft_has_an_after_cost_and_a_before_with_its_reason(): void
    {
        $first = $this->save();

        $after = $this->figure($first['id'], MeasurementKind::OptimizerCostAfter);
        $before = $this->figure($first['id'], MeasurementKind::OptimizerCostBefore);
        $this->assertSame('20.8', rtrim(rtrim((string) $after->value, '0'), '.'));
        $this->assertSame('cost_report', $after->source_kind->value);
        $this->assertNull($before->value);
        $this->assertSame('measurements.no_baseline_version', $before->reason);
    }

    public function test_a_second_draft_is_measured_against_the_first(): void
    {
        $first = $this->save();
        $second = $this->save();

        $before = $this->figure($second['id'], MeasurementKind::OptimizerCostBefore);
        $after = $this->figure($second['id'], MeasurementKind::OptimizerCostAfter);
        $this->assertNotNull($before->value);
        $this->assertSame(rtrim(rtrim((string) $this->figure($first['id'], MeasurementKind::OptimizerCostAfter)->value, '0'), '.'), rtrim(rtrim((string) $before->value, '0'), '.'));
        $this->assertSame((string) $after->value, (string) $before->value);
        $this->assertSame($first['id'], $before->context['baseline_version_id']);
    }

    public function test_the_version_provenance_keeps_the_price_the_optimizer_used(): void
    {
        $version = FormulaVersion::query()->findOrFail($this->save()['id']);

        $used = collect($version->provenance->used_values);
        $this->assertCount(2, $used);
        $this->assertEqualsCanonicalizing([$this->water->id, $this->surfactant->id], $used->pluck('materialId')->all());
        $this->assertSame(['L2_supplier_tds'], $used->pluck('confidence')->unique()->all());
        $this->assertSame($this->source->id, $used->first()['sourceId']);
    }
}
