<?php

namespace Tests\Feature\StartingPoints;

use App\Exceptions\Domain\AssistantException;
use App\Support\Assistant\AssistantToolRegistry;
use App\Support\Assistant\ToolContext;
use Database\Seeders\StartingPointSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** SP-1: the assistant quotes the stored ranges with their sources and never computes; no company data is read, so the consent gate does not apply. */
class GetStartingPointToolTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(StartingPointSeeder::class);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{ok: bool, data: array<string, mixed>, missing: list<array<string, mixed>>, warnings: list<string>}
     */
    private function tool(array $input): array
    {
        return app(AssistantToolRegistry::class)->get('get_starting_point')($input, new ToolContext);
    }

    public function test_it_quotes_the_stored_range_with_its_source_locator_quote_and_confidence(): void
    {
        $answer = $this->tool(['productFamily' => 'alcohol_disinfectant', 'role' => 'humectant']);

        $this->assertTrue($answer['ok']);
        $this->assertSame('suggestion', $answer['data']['status']);
        $range = $answer['data']['roles'][0]['ranges'][0];
        $this->assertSame(['Glycerol', 'v/v', null, '1.45', null, 'L5_reference'], [$range['materialClass'], $range['basis'], $range['min'], $range['typical'], $range['max'], $range['confidence']]);
        $this->assertStringContainsString('Guide to Local Production', $range['source']);
        $this->assertSame('Glycerol 1.45% (v/v)', $range['quote']);
        $this->assertSame('2026-12-04', $range['retrievedOn']);
    }

    public function test_a_role_with_no_sourced_range_is_reported_missing_never_filled_in(): void
    {
        $answer = $this->tool(['productFamily' => 'dish_liquid']);

        $this->assertFalse($answer['ok']);
        $this->assertSame(['amphoteric_surfactant', 'anionic_surfactant', 'electrolyte', 'fragrance', 'ph_adjuster'], collect($answer['data']['roles'])->pluck('role')->sort()->values()->all());
        $this->assertSame(['role:colorant', 'role:preservative', 'role:water'], collect($answer['missing'])->pluck('property')->sort()->values()->all());
        $this->assertSame('starting_points.no_sourced_range', $answer['missing'][0]['reason']);
    }

    public function test_a_partly_covered_family_returns_its_ranges_and_names_the_roles_without_one(): void
    {
        $answer = $this->tool(['productFamily' => 'shampoo']);

        $this->assertFalse($answer['ok']);
        $this->assertSame(['amphoteric_surfactant', 'anionic_surfactant', 'chelating_agent', 'electrolyte', 'ph_adjuster', 'preservative'], collect($answer['data']['roles'])->pluck('role')->sort()->values()->all());
        $this->assertSame(['role:colorant', 'role:fragrance', 'role:water'], collect($answer['missing'])->pluck('property')->sort()->values()->all());
        $this->assertLessThanOrEqual(40, count($answer['data']['roles'][0]['ranges']));
    }

    public function test_the_formulas_are_quoted_with_their_basis_and_that_they_cannot_be_imported(): void
    {
        $formulas = $this->tool(['productFamily' => 'alcohol_disinfectant'])['data']['formulas'];

        $this->assertSame(['who_handrub_formulation_1', 'who_handrub_formulation_2'], array_column($formulas, 'code'));
        $this->assertSame(['v/v', false], [$formulas[0]['basis'], $formulas[0]['importable']]);
    }

    public function test_it_reads_no_company_data_so_it_needs_no_consent_and_refuses_unknown_keys_and_families(): void
    {
        $tool = app(AssistantToolRegistry::class)->get('get_starting_point');

        $this->assertSame([], $tool->dataCategories(['productFamily' => 'shampoo']));
        $this->assertToolThrows(AssistantException::class, fn () => $this->tool(['productFamily' => 'shampoo', 'hack' => 'x']), 'hack');
        $this->assertFalse($this->tool(['productFamily' => 'not_a_family'])['ok']);
    }

    /** @param  class-string<\Throwable>  $class */
    private function assertToolThrows(string $class, callable $callback, string $contains): void
    {
        try {
            $callback();
            $this->fail('Expected '.$class);
        } catch (\Throwable $exception) {
            $this->assertInstanceOf($class, $exception);
            $this->assertStringContainsString($contains, $exception->getMessage());
        }
    }
}
