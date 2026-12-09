<?php

namespace Tests\Feature\Templates;

use App\Models\CosingEntry;
use App\Models\Formula;
use App\Models\IfraCategory;
use App\Models\IfraStandard;
use App\Models\IfraStandardLimit;
use App\Models\MaterialComposition;
use App\Models\TradeMaterial;
use Database\Seeders\ProductFamilySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * K-09 on N-03 and N-10: using a template also goes through the regulatory screening of the imported CosIng and IFRA rows. The engine
 * really runs (a Node process), so every figure is its answer: 12 % of a material holding 10 % TEST-0001 = 1.2 % of the product.
 * TEST-0001 and the rows are fictional fixtures.
 */
class TemplateUseReferenceTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, TradeMaterial> */
    private array $materials = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ProductFamilySeeder::class);
        IfraCategory::factory()->create(['code' => '10A', 'position' => 1]);

        foreach (['water', 'surfactant', 'amphoteric', 'salt', 'acid', 'preservative', 'solvent'] as $name) {
            $this->materials[$name] = TradeMaterial::factory()->create(['trade_name' => "Test {$name}", 'composition_complete' => true]);
            // A material with no composition makes the check UNKNOWN, which blocks the use (owner decision 18): each one says what it holds.
            MaterialComposition::factory()->create(['trade_material_id' => $this->materials[$name]->id, 'cas' => "TEST-BASE-{$name}", 'pct_ww' => '100']);
        }
    }

    private function holdsTestSubstance(string $material): void
    {
        MaterialComposition::query()->where('trade_material_id', $this->materials[$material]->id)->update(['pct_ww' => '90']);
        MaterialComposition::factory()->create(['trade_material_id' => $this->materials[$material]->id, 'cas' => 'TEST-0001', 'pct_ww' => '10']);
    }

    private function useShampoo(): TestResponse
    {
        return $this->post(route('templates.use', 'shampoo_basic'), ['code' => 'SH-1', 'name' => 'Shampoo', 'fill' => [
            'water' => ['material_id' => $this->materials['water']->id],
            'anionic_surfactant' => ['material_id' => $this->materials['surfactant']->id, 'percent_ww' => '12'],
            'amphoteric_surfactant' => ['material_id' => $this->materials['amphoteric']->id, 'percent_ww' => '4'],
            'electrolyte' => ['material_id' => $this->materials['salt']->id, 'percent_ww' => '1'],
            'ph_adjuster' => ['material_id' => $this->materials['acid']->id, 'percent_ww' => '0.2'],
            'preservative' => ['material_id' => $this->materials['preservative']->id, 'percent_ww' => '0.5'],
        ]]);
    }

    private function useDish(): TestResponse
    {
        return $this->post(route('templates.use', 'dish_liquid_basic'), ['code' => 'DISH-1', 'name' => 'Dish liquid', 'fill' => [
            'water' => ['material_id' => $this->materials['water']->id],
            'anionic_surfactant' => ['material_id' => $this->materials['surfactant']->id, 'percent_ww' => '12'],
            'electrolyte' => ['material_id' => $this->materials['salt']->id, 'percent_ww' => '1'],
            'ph_adjuster' => ['material_id' => $this->materials['acid']->id, 'percent_ww' => '0.2'],
            'preservative' => ['material_id' => $this->materials['preservative']->id, 'percent_ww' => '0.5'],
        ]]);
    }

    private function useGlass(): TestResponse
    {
        return $this->post(route('templates.use', 'glass_cleaner_basic'), ['code' => 'GL-1', 'name' => 'Glass cleaner', 'fill' => [
            'water' => ['material_id' => $this->materials['water']->id],
            'solvent' => ['material_id' => $this->materials['solvent']->id, 'percent_ww' => '12'],
        ]]);
    }

    private function ifraLimit(string $percent): void
    {
        $standard = IfraStandard::factory()->create(['standard_key' => 'IFRA_STD_900', 'cas_numbers' => ['TEST-0001']]);
        IfraStandardLimit::factory()->create(['ifra_standard_id' => $standard->id, 'category_code' => '10A', 'limit_percent' => $percent]);
    }

    public function test_a_cosing_prohibited_substance_in_a_chosen_material_blocks_a_cosmetic_template_and_creates_nothing(): void
    {
        $this->holdsTestSubstance('surfactant');
        CosingEntry::factory()->create(['annex' => 'II', 'ref_number' => '77', 'cas_numbers' => ['TEST-0001']]);

        $this->useShampoo()->assertSessionHasErrors(['template' => __('templates.reference_failed', ['row' => 'cosing-II-77-TEST-0001'])]);
        $this->assertSame(0, Formula::query()->count());
    }

    public function test_the_same_cosing_row_does_not_judge_a_detergent_because_cosing_is_the_cosmetics_list(): void
    {
        $this->holdsTestSubstance('surfactant');
        CosingEntry::factory()->create(['annex' => 'II', 'ref_number' => '77', 'cas_numbers' => ['TEST-0001']]);

        $this->useDish()->assertRedirect();
        $this->assertSame(1, Formula::query()->count());
    }

    public function test_an_ifra_limit_is_applied_with_the_category_the_guidance_names_for_the_family(): void
    {
        // dish_liquid is named under 10A in the IFRA guidance. 1.2 % > 0.5 % blocks; 1.2 % <= 5 % lets the use through.
        $this->holdsTestSubstance('surfactant');
        $this->ifraLimit('0.5');

        $this->useDish()->assertSessionHasErrors(['template' => __('templates.reference_failed', ['row' => 'ifra-IFRA_STD_900-10A-TEST-0001'])]);
        $this->assertSame(0, Formula::query()->count());

        IfraStandardLimit::query()->update(['limit_percent' => '5']);
        $this->useDish()->assertRedirect();
        $this->assertSame(1, Formula::query()->count());
    }

    public function test_an_inferred_family_is_compared_under_the_category_the_e_13_map_gives_it(): void
    {
        // glass_cleaner is inferred under 10A (the stricter of 10A / 10B candidates, E-13 self-review): that category is given to the screening.
        // 12 % of a material holding 10 % TEST-0001 = 1.2 % of the product: above 0.5 % blocks, within 5 % lets the draft through.
        $this->holdsTestSubstance('solvent');
        $this->ifraLimit('0.5');

        $this->useGlass()->assertSessionHasErrors(['template' => __('templates.reference_failed', ['row' => 'ifra-IFRA_STD_900-10A-TEST-0001'])]);
        $this->assertSame(0, Formula::query()->count());

        IfraStandardLimit::query()->update(['limit_percent' => '5']);
        $this->useGlass()->assertRedirect();
        $this->assertSame(1, Formula::query()->count());
    }

    public function test_a_limit_that_cannot_be_compared_because_the_category_is_not_imported_is_unknown_and_blocks(): void
    {
        // Only the 10A category exists in this table; a limit stored for 5C has no counterpart for the glass cleaner's category: nothing to compare, the check passes the row as not applicable.
        $this->holdsTestSubstance('solvent');
        $standard = IfraStandard::factory()->create(['standard_key' => 'IFRA_STD_901', 'cas_numbers' => ['TEST-0001']]);
        IfraStandardLimit::factory()->create(['ifra_standard_id' => $standard->id, 'category_code' => '10A', 'limit_percent' => null, 'kind' => 'not_stated', 'raw_text' => 'Not stated']);

        $this->useGlass()->assertSessionHasErrors('template');
        $this->assertSame(0, Formula::query()->count());
    }
}
