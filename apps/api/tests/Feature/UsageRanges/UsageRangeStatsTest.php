<?php

namespace Tests\Feature\UsageRanges;

use App\Exceptions\Domain\UsageRangeImportException;
use App\Support\Engine\EngineRunner;
use App\Support\UsageRanges\CpdatRecord;
use App\Support\UsageRanges\FractionScale;
use App\Support\UsageRanges\UsageRangeAggregator;
use Tests\TestCase;

/**
 * The same hand-computed cases as packages/engine/src/starting-points/usage-stats.test.ts (percent values), now through the real engine script: PHP
 * groups and spools the records, the engine works out min / median / max.
 */
class UsageRangeStatsTest extends TestCase
{
    private function record(string $substance, string $low, string $high, ?string $central = null, string $type = 'shampoo', string $doc = 'd'): CpdatRecord
    {
        $l = FractionScale::parse($low);
        $h = FractionScale::parse($high);

        return new CpdatRecord($substance, $substance, null, $substance, 'Personal care', 'hair', $type, $doc, 'src', $l, $h, $central !== null ? FractionScale::parse($central) : null);
    }

    private function aggregator(): UsageRangeAggregator
    {
        return new UsageRangeAggregator(app(EngineRunner::class));
    }

    /** @param  list<CpdatRecord>  $records */
    private function stats(array $records, string $level = 'type'): array
    {
        $aggregator = $this->aggregator();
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

    public function test_fraction_scale_reads_the_source_text_as_exact_whole_units(): void
    {
        $this->assertSame(5 * 10 ** 15, FractionScale::parse('0.05'));
        $this->assertSame(10 ** 14, FractionScale::parse('0.001'));
        $this->assertSame(10 ** 17, FractionScale::parse('1'));
        $this->assertSame(0, FractionScale::parse('0E-15'));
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
        $a = $this->aggregator();
        $b = $this->aggregator();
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
        $this->assertSame([], $this->aggregator()->groups(), 'an aggregator that was given nothing has no groups');
    }

    public function test_many_groups_cross_batch_and_bucket_boundaries_with_the_same_numbers(): void
    {
        config(['usage_ranges.stats.buckets' => 3, 'usage_ranges.stats.batch_groups' => 4, 'usage_ranges.stats.batch_values' => 7]);
        $aggregator = $this->aggregator();

        for ($substance = 1; $substance <= 10; $substance++) {
            // Substance n: records n, n + 1, n + 2, n + 4 percent -> min n, median n + 1.5, max n + 4.
            foreach ([0, 1, 2, 4] as $offset) {
                $fraction = number_format(($substance + $offset) / 100, 2, '.', '');
                $aggregator->add($this->record("S{$substance}", $fraction, $fraction, $fraction, 'shampoo', "d{$offset}"));
            }
        }

        $found = [];
        foreach ($aggregator->groups() as $group) {
            if ($group->level->value === 'type') {
                $found[$group->substanceKey] = [$group->records, $group->documents, $group->minPercent, $group->medianPercent, $group->maxPercent];
            }
        }

        $this->assertCount(10, $found);
        foreach (range(1, 10) as $n) {
            $this->assertSame([4, 4, (string) $n, (string) ($n + 1.5), (string) ($n + 4)], $found["S{$n}"]);
        }
    }

    public function test_the_engine_refusing_a_figure_stops_the_import_instead_of_storing_a_guess(): void
    {
        $aggregator = $this->aggregator();
        // A reversed range cannot reach the engine from the reader, but if it ever did the engine says so and the importer stops.
        $aggregator->add(new CpdatRecord('X', 'X', null, 'X', 'Personal care', 'hair', 'shampoo', 'd', 's', 5 * 10 ** 15, 10 ** 15, null));

        $this->assertThrowsException(UsageRangeImportException::class, fn () => $aggregator->groups());
    }
}
