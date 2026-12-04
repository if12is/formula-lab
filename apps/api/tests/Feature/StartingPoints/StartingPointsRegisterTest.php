<?php

namespace Tests\Feature\StartingPoints;

use App\Actions\StartingPoints\RenderStartingPointsRegisterAction;
use Database\Seeders\StartingPointSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** SP-1: the source register in plan/ is what the code generates (`php artisan starting-points:export` rewrites it). */
class StartingPointsRegisterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(StartingPointSeeder::class);
    }

    public function test_the_register_in_plan_is_what_the_code_generates(): void
    {
        $this->assertSame(app(RenderStartingPointsRegisterAction::class)(), file_get_contents((string) config('starting_points.register_path')), 'run php artisan starting-points:export');
    }

    public function test_the_register_names_every_source_with_its_url_date_and_quotes_and_lists_the_roles_with_no_range(): void
    {
        $register = app(RenderStartingPointsRegisterAction::class)();

        foreach (['cosing-annex-v', 'cosing-annex-iii', 'cosing-annex-vi', 'who-handrub-guide', 'oiml-r22'] as $source) {
            $this->assertStringContainsString("`{$source}`", $register);
        }
        $this->assertStringContainsString('https://api.tech.ec.europa.eu/cosing20/1.0/api/annexes/V/export-csv', $register);
        $this->assertStringContainsString('2026-12-04', $register);
        $this->assertStringContainsString('Glycerol 1.45% (v/v)', $register);
        $this->assertStringContainsString('| سائل أطباق (`dish_liquid`) | 0 / 8 |', $register);
        $this->assertStringContainsString('| شامبو (`shampoo`) | 1 / 9 |', $register);
        $this->assertStringNotContainsString('L7', $register);
    }
}
