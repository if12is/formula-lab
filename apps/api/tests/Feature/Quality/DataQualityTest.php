<?php

namespace Tests\Feature\Quality;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Enums\Confidence;
use App\Enums\ProductTier;
use App\Exceptions\Domain\ImmutableRecordException;
use App\Models\DataQualityRun;
use App\Models\DataQualityUse;
use App\Models\Formula;
use App\Models\TierProfile;
use App\Models\User;
use App\Services\Quality\DataQualitySnapshotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsTierMaterials;
use Tests\TestCase;

/**
 * X-01: the share of each level among the values calculations used. TEST-FIXTURE numbers: the two optimizer prices are both L2, so the
 * optimizer's family has 2 used values, both L2 = 100.000 %. Rows added by hand: 1 L1, 1 L5, 1 unknown, 1 missing in another family
 * -> used 3 (known 2, unknown 1), L1 33.333 %, L5 33.333 %, unknown 33.333 %, missing counted apart.
 */
class DataQualityTest extends TestCase
{
    use BuildsTierMaterials, RefreshDatabase;

    private function optimizedDraft(): void
    {
        $this->tierMaterials();
        $formula = Formula::factory()->create(['tenant_id' => app(EnsureDefaultTenantAction::class)()->getKey(), 'product_type' => 'shampoo', 'tier' => ProductTier::Economy]);
        TierProfile::factory()->create([
            'tenant_id' => $formula->tenant_id, 'product_type' => 'shampoo', 'tier' => ProductTier::Economy, 'source_id' => $this->source->id,
            'profile' => ['targetRetailPrice' => ['per' => 'kg', 'value' => null], 'constraints' => [
                'totalActiveMinPct' => '10', 'totalActiveMaxPct' => null, 'maxCostEGPperKg' => null,
                'functionBounds' => [], 'requiredMaterials' => [], 'forbiddenMaterials' => [], 'materialBounds' => [], 'measuredRequirements' => [],
            ]],
        ]);
        $this->postJson('/tiers/versions', ['formula_id' => $formula->id, 'tier' => 'economy', 'qs_material_id' => $this->water->id])->assertCreated();
    }

    /** @return array<string, mixed> */
    private function props(TestResponse $response): array
    {
        $props = $response->original->getData()['page']['props'];
        unset($props['translations'], $props['fieldAudience'], $props['assistant']);

        return $props;
    }

    private function owner(): User
    {
        return User::factory()->create(['role' => 'owner']);
    }

    public function test_a_snapshot_counts_what_the_optimizer_used_and_keeps_it_append_only(): void
    {
        $this->optimizedDraft();

        $run = app(DataQualitySnapshotService::class)->take($this->owner());

        $uses = DataQualityUse::query()->where('run_id', $run->id)->where('calc', 'formula_version')->get();
        $this->assertCount(2, $uses);
        $this->assertSame([Confidence::L2SupplierTds], $uses->pluck('confidence')->unique()->all());
        $this->assertSame('100.000', $run->report['byCalc']['formula_version']['levels'][1]['sharePct'] ?? $run->report['byCalc']['formula_version']['levels'][0]['sharePct']);
        $this->assertSame(64, strlen($run->input_hash));
        $this->assertThrowsException(ImmutableRecordException::class, fn () => $run->update(['uses_count' => 0]));
    }

    public function test_the_page_shows_shares_with_unknown_and_missing_apart_and_filters_by_family(): void
    {
        $this->optimizedDraft();
        $tenant = (string) app(EnsureDefaultTenantAction::class)()->getKey();
        $run = DataQualityRun::factory()->create(['tenant_id' => $tenant, 'taken_at' => now()->addDay()]);
        $row = fn (array $state) => DataQualityUse::factory()->create(['run_id' => $run->id, 'calc' => 'cost_report', 'family' => 'detergent', ...$state]);
        $row(['confidence' => 'L1_coa_batch', 'status' => 'known']);
        $row(['confidence' => 'L5_reference', 'status' => 'known']);
        $row(['confidence' => null, 'status' => 'unknown']);
        $row(['confidence' => null, 'status' => 'missing', 'reason' => 'cost.price_missing']);

        $props = $this->props($this->actingAs($this->owner())->get(route('data-quality.index', ['family' => 'detergent']))->assertOk());

        $overall = $props['summary']['overall'];
        $this->assertSame(['3', '2', '1', '1'], [$overall['used'], $overall['known'], $overall['unknown'], $overall['missing']]);
        $this->assertSame('33.333', $overall['unknownSharePct']);
        $this->assertCount(4, $props['list']['rows']);
        $this->assertEqualsCanonicalizing(['unknown', 'missing'], array_column(array_slice($props['list']['rows'], 0, 2), 'status'), 'Levelless values come first, then the weakest levels.');
        $this->assertSame('L1_coa_batch', $props['list']['rows'][3]['confidence']);
    }

    public function test_the_production_role_gets_no_cost_calculations(): void
    {
        $this->optimizedDraft();
        app(DataQualitySnapshotService::class)->take($this->owner());

        $props = $this->props($this->actingAs(User::factory()->create(['role' => 'production']))->get(route('data-quality.index'))->assertOk());

        $this->assertNotContains('formula_version', array_column($props['calcs'], 'value'));
        $this->assertNotContains('cost_report', array_column($props['calcs'], 'value'));
        $this->assertNull($props['unrecorded_versions']);
        $this->assertStringNotContainsString('formula_version', json_encode($props['summary']['by_calc']));
    }

    public function test_the_snapshot_button_takes_a_new_run(): void
    {
        $this->optimizedDraft();

        $this->actingAs($this->owner())->post(route('data-quality.snapshot'))->assertRedirect(route('data-quality.index'));

        $this->assertSame(1, DataQualityRun::query()->count());
    }
}
