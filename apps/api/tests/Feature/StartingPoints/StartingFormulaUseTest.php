<?php

namespace Tests\Feature\StartingPoints;

use App\Models\Formula;
use App\Models\ProductFamily;
use App\Models\StartingFormula;
use App\Models\TradeMaterial;
use Database\Seeders\StartingPointSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * SP-1: "Use as starting point". The fixture formula is 33.3 + 33.3 + 33.4 = 100 (arithmetic for the tests, not a recommendation).
 * Each role takes a material the person chose; a role with none is not a line and not a zero.
 */
class StartingFormulaUseTest extends TestCase
{
    use RefreshDatabase;

    private StartingFormula $formula;

    /** @var array<string, TradeMaterial> */
    private array $materials = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(StartingPointSeeder::class);
        $this->formula = StartingFormula::factory()->create([
            'code' => 'fixture_dish',
            'product_family_id' => ProductFamily::query()->where('code', 'dish_liquid')->value('id'),
        ]);

        foreach (['surfactant', 'water', 'salt'] as $name) {
            $this->materials[$name] = TradeMaterial::factory()->create(['trade_name' => "Test {$name}"]);
        }
    }

    /** @param  array<string, mixed>  $override */
    private function use(array $override = [])
    {
        return $this->post(route('starting-points.use', 'fixture_dish'), [
            'code' => 'SP-1',
            'name' => 'From a suggestion',
            'map' => ['anionic_surfactant' => $this->materials['surfactant']->id, 'water' => $this->materials['water']->id, 'electrolyte' => $this->materials['salt']->id],
            ...$override,
        ]);
    }

    public function test_every_role_mapped_makes_a_draft_that_sums_to_100_linked_to_family_template_and_suggestion(): void
    {
        $response = $this->use();

        $formula = Formula::query()->where('code', 'SP-1')->sole();
        $response->assertRedirect(route('formulas.versions.edit', [$formula, 1]))->assertSessionHas('success', __('starting_points.used'))->assertSessionMissing('warning');

        $this->assertSame('dish_liquid', $formula->productFamily->code);
        $this->assertSame('dish_liquid_basic', $formula->formulaTemplate->code);
        $this->assertSame($this->formula->id, $formula->starting_formula_id);
        $this->assertSame('draft', $formula->versions->sole()->status->value);

        $lines = $formula->versions->sole()->lines()->orderBy('line_no')->get();
        $this->assertSame(['33.3', '33.3', '33.4'], $lines->map(fn ($line) => rtrim(rtrim((string) $line->percent_ww, '0'), '.'))->all());
        $this->assertSame([false, false, false], $lines->map(fn ($line) => $line->is_qs)->all());
    }

    public function test_a_role_with_no_material_is_not_a_line_and_not_a_zero_and_the_person_is_told_what_is_missing(): void
    {
        $response = $this->use(['map' => ['anionic_surfactant' => $this->materials['surfactant']->id, 'electrolyte' => $this->materials['salt']->id, 'water' => null]]);

        $formula = Formula::query()->where('code', 'SP-1')->sole();
        $lines = $formula->versions->sole()->lines()->orderBy('line_no')->get();

        // 33.3 + 33.4 = 66.7 is what the draft holds; the water share is simply absent, never 0.
        $this->assertCount(2, $lines);
        $this->assertSame(['33.3', '33.4'], $lines->map(fn ($line) => rtrim(rtrim((string) $line->percent_ww, '0'), '.'))->all());
        $response->assertSessionHas('warning', __('starting_points.used_unmapped', ['roles' => __('families.roles.water'), 'total' => '66.7']));
    }

    public function test_nothing_mapped_is_refused_and_creates_nothing(): void
    {
        $this->use(['map' => []])->assertSessionHasErrors(['starting_formula']);

        $this->assertSame(0, Formula::query()->count());
    }

    public function test_a_volume_basis_formula_cannot_become_a_draft(): void
    {
        $this->post(route('starting-points.use', 'who_handrub_formulation_1'), [
            'code' => 'SP-2',
            'name' => 'WHO',
            'map' => ['alcohol_active' => $this->materials['surfactant']->id],
        ])->assertSessionHasErrors(['starting_formula' => __('starting_points.exceptions.not_usable', ['details' => __('starting_points.reasons.not_importable')])]);

        $this->assertSame(0, Formula::query()->count());
    }

    public function test_a_role_that_is_not_the_formulas_is_refused(): void
    {
        $this->use(['map' => ['propellant' => $this->materials['surfactant']->id]])->assertSessionHasErrors(['starting_formula']);

        $this->assertSame(0, Formula::query()->count());
    }

    public function test_the_code_is_required_unique_and_the_material_must_exist(): void
    {
        $this->use()->assertRedirect();

        $this->use()->assertSessionHasErrors(['code']);
        $this->use(['code' => 'SP-3', 'map' => ['anionic_surfactant' => '00000000-0000-4000-8000-000000000000']])->assertSessionHasErrors(['map.anionic_surfactant']);
        $this->use(['code' => '', 'name' => ''])->assertSessionHasErrors(['code', 'name']);
        $this->assertSame(1, Formula::query()->count());
    }

    public function test_the_editor_shows_the_family_ranges_and_where_the_formula_started(): void
    {
        $this->use()->assertRedirect();
        $formula = Formula::query()->where('code', 'SP-1')->sole();

        $this->get(route('formulas.versions.edit', [$formula, 1]))->assertInertia(fn ($page) => $page
            ->component('Formulas/Editor')
            ->where('startingPoints.origin.code', 'fixture_dish')
            ->where('startingPoints.origin.status', 'suggestion')
            ->where('startingPoints.family.code', 'dish_liquid')
            ->has('startingPoints.no_sourced_range', 3));
    }

    public function test_a_cosmetic_formula_s_editor_lists_the_sourced_preservative_ranges_with_their_sources(): void
    {
        $formula = Formula::factory()->create(['product_family_id' => ProductFamily::query()->where('code', 'shampoo')->value('id'), 'product_type' => 'shampoo']);
        $formula->versions()->create(['version' => 1, 'hash' => str_repeat('a', 64), 'status' => 'draft']);

        $this->get(route('formulas.versions.edit', [$formula, 1]))->assertInertia(fn ($page) => $page
            ->where('startingPoints.origin', null)
            ->has('startingPoints.roles', 6)
            ->where('startingPoints.roles', fn ($roles) => collect($roles)->firstWhere('role', 'preservative') !== null
                && count(collect($roles)->firstWhere('role', 'preservative')['rows']) >= 17
                && collect(collect($roles)->firstWhere('role', 'preservative')['rows'])->contains(fn ($row) => str_contains($row['source']['title'], 'Annex V')))
            ->has('startingPoints.no_sourced_range', 3));
    }
}
