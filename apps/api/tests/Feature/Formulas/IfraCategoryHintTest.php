<?php

namespace Tests\Feature\Formulas;

use App\Models\Formula;
use App\Models\IfraCategory;
use App\Models\ProductFamily;
use App\Models\TradeMaterial;
use App\Services\Formula\FormulaVersionService;
use App\Support\Families\FamilyData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** L-09: the editor is handed the imported IFRA categories and, for the formula's family, the category the IFRA guidance gives it (a hint with its basis). */
class IfraCategoryHintTest extends TestCase
{
    use RefreshDatabase;

    private function editorFor(?string $familyCode): TestResponse
    {
        $family = $familyCode === null ? null : ProductFamily::factory()->create(['code' => $familyCode]);
        $formula = Formula::factory()->create(['product_family_id' => $family?->id, 'product_type' => $familyCode ?? 'free_text_type']);
        app(FormulaVersionService::class)->createVersion($formula, [
            ['trade_material_id' => TradeMaterial::factory()->create()->id, 'percent_ww' => '100'],
        ], null);

        return $this->get(route('formulas.versions.edit', [$formula, 1]));
    }

    public function test_a_family_the_guidance_names_gets_its_category_as_a_named_suggestion(): void
    {
        IfraCategory::factory()->create(['code' => '10A', 'position' => 1, 'description' => 'Household care']);

        $this->editorFor('dish_liquid')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('formula.ifra_hints.suggestion.category', '10A')
            ->where('formula.ifra_hints.suggestion.basis', 'named')
            ->where('formula.ifra_hints.suggestion.agrees_with_registry', true)
            ->where('formula.ifra_hints.suggestion.confidence', 'L4_regulatory_db')
            ->has('formula.ifra_hints.categories', 1)
            ->where('formula.ifra_hints.categories.0', ['code' => '10A', 'description' => 'Household care']));
    }

    public function test_an_inferred_family_shows_its_basis_the_other_candidates_and_where_the_registry_disagrees(): void
    {
        $this->editorFor('glass_cleaner')->assertInertia(fn (Assert $page) => $page
            ->where('formula.ifra_hints.suggestion.category', '10A')
            ->where('formula.ifra_hints.suggestion.basis', 'inferred')
            ->where('formula.ifra_hints.suggestion.candidates', ['10B'])
            ->where('formula.ifra_hints.suggestion.registry_category', '10B')
            ->where('formula.ifra_hints.suggestion.agrees_with_registry', false));
    }

    public function test_a_family_the_guidance_does_not_settle_gets_an_unmapped_hint_with_no_category(): void
    {
        $this->editorFor('sunscreen')->assertInertia(fn (Assert $page) => $page
            ->where('formula.ifra_hints.suggestion.category', null)
            ->where('formula.ifra_hints.suggestion.basis', 'unmapped'));
    }

    public function test_a_formula_without_a_registry_family_gets_no_suggestion_and_removed_categories_are_not_listed(): void
    {
        IfraCategory::factory()->create(['code' => '4', 'position' => 1]);
        IfraCategory::factory()->create(['code' => '5A', 'position' => 2, 'removed_at' => now()]);

        $this->editorFor(null)->assertInertia(fn (Assert $page) => $page
            ->where('formula.ifra_hints.suggestion', null)
            ->has('formula.ifra_hints.categories', 1)
            ->where('formula.ifra_hints.categories.0.code', '4'));
    }

    public function test_every_family_of_the_registry_has_a_map_entry_and_its_category_is_never_filled_in_by_php(): void
    {
        $data = app(FamilyData::class);

        foreach ($data->registry()['families'] as $family) {
            $mapping = $data->ifraMappingFor($family['code']);
            $this->assertNotNull($mapping, $family['code']);
            $this->assertSame($family['ifraCategory'], $mapping['familyFileCategory'], $family['code']);
            $this->assertSame($mapping['ifraCategory'] === null, $mapping['basis'] === 'unmapped', $family['code']);
        }

        $this->assertNull($data->ifraMappingFor('not_a_family'));
    }
}
