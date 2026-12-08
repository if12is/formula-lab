<?php

namespace Tests\Feature\Tiers;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Actions\Tiers\ImportTierProfilesAction;
use App\Enums\DataVerification;
use App\Enums\ProductTier;
use App\Exceptions\Domain\InvalidTierProfilesDataException;
use App\Models\Formula;
use App\Models\Source;
use App\Models\TierProfile;
use Database\Seeders\TierProfileSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** J-02: the shipped tier profiles of the 5 MVP products load as self_reviewed, with only sourced figures, and never overwrite a person's profile. */
class ImportTierProfilesTest extends TestCase
{
    use RefreshDatabase;

    private function tenantId(): string
    {
        return (string) app(EnsureDefaultTenantAction::class)()->getKey();
    }

    public function test_it_loads_fifteen_profiles_self_reviewed_under_one_opened_source(): void
    {
        $this->assertSame(['created' => 15, 'kept' => 0], app(ImportTierProfilesAction::class)());

        $profiles = TierProfile::query()->with('source')->get();
        $this->assertCount(15, $profiles);
        $this->assertSame(['bar_soap', 'dish_liquid', 'floor_cleaner', 'hand_soap', 'shampoo'], $profiles->pluck('product_type')->unique()->sort()->values()->all());
        $this->assertSame([DataVerification::SelfReviewed], $profiles->pluck('verification')->unique()->values()->all());
        $this->assertCount(1, $profiles->pluck('source_id')->unique());
        $this->assertStringContainsString('self-reviewed', $profiles->first()->source->title);
        $this->assertStringContainsString('heraproject.com', (string) $profiles->first()->source->url);
    }

    public function test_the_figures_are_the_sourced_fragrance_range_and_everything_else_is_null(): void
    {
        app(ImportTierProfilesAction::class)();

        foreach (ProductTier::cases() as $tier) {
            $dish = TierProfile::query()->where('product_type', 'dish_liquid')->where('tier', $tier)->sole()->profile;
            $this->assertEquals([['function' => 'fragrance', 'min' => '0.2', 'max' => '1']], $dish['constraints']['functionBounds']);
            $this->assertNull($dish['constraints']['totalActiveMinPct']);
            $this->assertNull($dish['constraints']['maxCostEGPperKg']);
            $this->assertNull($dish['targetRetailPrice']['value']);

            $shampoo = TierProfile::query()->where('product_type', 'shampoo')->where('tier', $tier)->sole()->profile;
            $this->assertSame([], $shampoo['constraints']['functionBounds']);
        }
    }

    public function test_running_again_keeps_every_profile_and_a_persons_profile_is_never_overwritten(): void
    {
        TierProfile::factory()->create(['product_type' => 'shampoo', 'tier' => ProductTier::Economy, 'verification' => DataVerification::Pending]);

        $this->assertSame(['created' => 14, 'kept' => 1], app(ImportTierProfilesAction::class)());
        $this->assertSame(['created' => 0, 'kept' => 15], app(ImportTierProfilesAction::class)());
        $this->assertSame(DataVerification::Pending, TierProfile::query()->where('product_type', 'shampoo')->where('tier', ProductTier::Economy)->sole()->verification);
    }

    public function test_a_file_that_claims_more_than_a_self_review_or_has_an_unsourced_figure_loads_nothing(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'tiers');
        $document = json_decode((string) file_get_contents((string) config('tiers.data_path')), true);

        config(['tiers.data_path' => $path]);
        file_put_contents($path, json_encode([...$document, 'review' => 'verified']));
        $this->assertThrowsException(InvalidTierProfilesDataException::class, fn () => app(ImportTierProfilesAction::class)());

        $document['profiles'][0]['constraints']['totalActiveMinPct'] = '10';
        file_put_contents($path, json_encode($document));
        $this->assertThrowsException(InvalidTierProfilesDataException::class, fn () => app(ImportTierProfilesAction::class)());

        $this->assertSame(0, TierProfile::query()->count());
        unlink($path);
    }

    public function test_the_seeder_loads_them_and_the_screen_shows_the_review_status_and_the_function_bound(): void
    {
        $this->seed(TierProfileSeeder::class);
        $formula = Formula::factory()->create(['tenant_id' => $this->tenantId(), 'product_type' => 'floor_cleaner', 'tier' => ProductTier::Mid]);

        $this->get('/tiers?formula='.$formula->id.'&tier=mid')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('profile.saved', true)
            ->where('profile.verification', 'self_reviewed')
            ->where('profile.function_bounds', [['function' => 'fragrance', 'min' => '0.2', 'max' => '1']])
            ->where('profile.total_active_min_pct', ''));
    }

    public function test_saving_the_form_keeps_the_function_bounds_while_the_source_stays_and_drops_them_when_it_changes(): void
    {
        $this->seed(TierProfileSeeder::class);
        $formula = Formula::factory()->create(['tenant_id' => $this->tenantId(), 'product_type' => 'dish_liquid', 'tier' => ProductTier::Economy]);
        $sourceId = TierProfile::query()->where('product_type', 'dish_liquid')->value('source_id');
        $payload = ['formula_id' => $formula->id, 'tier' => 'economy', 'total_active_min_pct' => '', 'total_active_max_pct' => '', 'max_cost_egp_per_kg' => '', 'target_per' => 'kg', 'target_value' => '', 'forbidden' => [], 'bounds' => [], 'source_id' => $sourceId];

        $this->put('/tiers/profile', $payload)->assertSessionHasNoErrors();
        $saved = TierProfile::query()->where('product_type', 'dish_liquid')->where('tier', ProductTier::Economy)->sole();
        $this->assertCount(1, $saved->profile['constraints']['functionBounds']);
        $this->assertSame(DataVerification::Pending, $saved->verification, 'a person\'s save is no longer the reviewed file');

        $this->put('/tiers/profile', [...$payload, 'source_id' => Source::factory()->create()->id])->assertSessionHasNoErrors();
        $this->assertSame([], $saved->fresh()->profile['constraints']['functionBounds']);
    }
}
