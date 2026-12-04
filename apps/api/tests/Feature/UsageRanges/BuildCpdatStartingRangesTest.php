<?php

namespace Tests\Feature\UsageRanges;

use App\Actions\StartingPoints\BuildCpdatStartingRangesAction;
use App\Models\UsageRange;
use App\Models\UsageRangeImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BuildCpdatStartingRangesTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function pick(string $cas): array
    {
        return ['families' => ['shampoo'], 'role' => 'electrolyte', 'general' => 'Personal care', 'family' => 'hair styling and care', 'type' => 'shampoo', 'cas' => $cas, 'context' => 'all'];
    }

    private function row(string $cas, int $records, string $min, string $median, string $max): void
    {
        UsageRange::factory()->create(['cas' => $cas, 'substance_name' => 'Sodium chloride', 'n_records' => $records, 'min_percent' => $min, 'median_percent' => $median, 'max_percent' => $max]);
    }

    public function test_a_pick_with_enough_records_becomes_a_sourced_range_with_zero_and_hundred_left_empty(): void
    {
        UsageRangeImport::factory()->create();
        $this->row('7647-14-5', 20, '0', '1.5', '100');

        $result = (new BuildCpdatStartingRangesAction)([$this->pick('7647-14-5')]);

        $this->assertSame([], $result['skipped']);
        $range = $result['ranges'][0];
        $this->assertSame([null, '1.5', null, 'w/w', 'L5_reference'], [$range['min'], $range['typical'], $range['max'], $range['basis'], $range['confidence']]);
        $this->assertStringContainsString('20 reported records', $range['quote']);
        $this->assertSame('cpdat-chemexpo', $range['sourceId']);
    }

    public function test_a_real_bound_is_kept_and_a_pick_with_too_few_or_no_records_is_skipped_not_invented(): void
    {
        UsageRangeImport::factory()->create();
        $this->row('7647-14-5', 20, '0.5', '2', '4.5');
        $this->row('56-81-5', 3, '1', '2', '3');

        $result = (new BuildCpdatStartingRangesAction)([$this->pick('7647-14-5'), $this->pick('56-81-5'), $this->pick('64-17-5')]);

        $this->assertSame(['0.5', '2', '4.5'], [$result['ranges'][0]['min'], $result['ranges'][0]['typical'], $result['ranges'][0]['max']]);
        $this->assertCount(1, $result['ranges']);
        $this->assertSame(['too_few_records', 'not_in_usage_ranges'], array_column($result['skipped'], 'reason'));
    }

    public function test_without_an_import_there_is_no_source_and_the_command_fails(): void
    {
        $this->assertNull((new BuildCpdatStartingRangesAction)([])['source']);
        $this->artisan('starting-points:cpdat')->assertFailed();
    }
}
