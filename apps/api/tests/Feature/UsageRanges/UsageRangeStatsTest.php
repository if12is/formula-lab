<?php

namespace Tests\Feature\UsageRanges;

use App\Support\UsageRanges\CpdatRecord;
use App\Support\UsageRanges\FractionScale;
use App\Support\UsageRanges\UsageRangeAggregator;
use Tests\TestCase;

/** The same hand-computed cases as packages/engine/src/starting-points/usage-stats.test.ts (percent values). */
class UsageRangeStatsTest extends TestCase
{
    private function record(string $substance, string $low, string $high, ?string $central = null, string $type = 'shampoo', string $doc = 'd'): CpdatRecord
    {
        $l = FractionScale::parse($low);
        $h = FractionScale::parse($high);
        $point = $central !== null ? FractionScale::parse($central) : intdiv($l + $h, 2);

        return new CpdatRecord($substance, $substance, null, $substance, 'Personal care', 'hair', $type, $doc, 'src', $l, $h, $point);
    }

    /** @param  list<CpdatRecord>  $records */
    private function stats(array $records, string $level = 'type'): array
    {
        $aggregator = new UsageRangeAggregator;
        foreach ($records as $record) {
            $aggregator->add($record);
        }
        foreach ($aggregator->groups() as $group) {
            if ($group->level->value === $level) {
                return [$group->records, $group->minPercent, $group->medianPercent, $group->maxPercent];
            }
        }

        return [];
    }

    public function test_fraction_scale_parses_and_prints_exact_percent(): void
    {
        $this->assertSame('5', FractionScale::toPercent((int) FractionScale::parse('0.05')));
        $this->assertSame('0.15', FractionScale::toPercent(FractionScale::median([FractionScale::parse('0.001'), FractionScale::parse('0.002')])));
        $this->assertSame('100', FractionScale::toPercent((int) FractionScale::parse('1')));
        $this->assertNull(FractionScale::parse('1.5'));
        $this->assertNull(FractionScale::parse('abc'));
    }

    public function test_odd_count_median_is_the_middle_value(): void
    {
        $records = [$this->record('A', '0.01', '0.01', '0.01'), $this->record('A', '0.03', '0.03', '0.03'), $this->record('A', '0.02', '0.02', '0.02')];
        $this->assertSame([3, '1', '2', '3'], $this->stats($records));
    }

    public function test_even_count_median_is_the_mean_of_the_two_middle_values(): void
    {
        $records = [$this->record('A', '0.10', '0.10', '0.10'), $this->record('A', '0.01', '0.01', '0.01'), $this->record('A', '0.04', '0.04', '0.04'), $this->record('A', '0.02', '0.02', '0.02')];
        $this->assertSame([4, '1', '3', '10'], $this->stats($records));
    }

    public function test_ranges_use_the_lowest_low_the_highest_high_and_the_midpoint_for_the_median(): void
    {
        $records = [$this->record('A', '0.01', '0.03'), $this->record('A', '0.02', '0.06'), $this->record('A', '0.05', '0.05', '0.05')];
        $this->assertSame([3, '1', '4', '6'], $this->stats($records));
    }

    public function test_result_does_not_depend_on_the_order_records_arrive_in(): void
    {
        $records = [$this->record('A', '0.01', '0.03'), $this->record('A', '0.02', '0.06'), $this->record('A', '0.05', '0.05', '0.05'), $this->record('B', '0.5', '0.5', '0.5')];
        $a = new UsageRangeAggregator;
        $b = new UsageRangeAggregator;
        foreach ($records as $r) {
            $a->add($r);
        }
        foreach (array_reverse($records) as $r) {
            $b->add($r);
        }

        $this->assertEquals($a->groups(), $b->groups());
    }

    public function test_family_level_pools_the_types_and_each_substance_is_kept_apart(): void
    {
        $records = [$this->record('A', '0.01', '0.01', '0.01', 'shampoo'), $this->record('A', '0.03', '0.03', '0.03', 'conditioner'), $this->record('B', '0.5', '0.5', '0.5', 'shampoo')];

        $this->assertSame([2, '1', '2', '3'], $this->stats($records, 'family'));
        $groups = (new UsageRangeAggregator)->groups();
        $this->assertSame([], $groups);
    }
}
