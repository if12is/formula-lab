<?php

namespace Tests\Unit\ReferenceData;

use App\Enums\ReferenceData\SoapCodexVerdict;
use App\Support\ReferenceData\SoapCodexComparator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * E-08: the range comparison, with hand-worked cases on MADE-UP numbers (inclusive bounds, open ends, a single typical value). The numbers stand for no
 * oil: only the relation between the two ranges is under test.
 */
class SoapCodexComparatorTest extends TestCase
{
    /** @return array<string, array{array<string, string|null>, array<string, string|null>, SoapCodexVerdict}> */
    public static function cases(): array
    {
        $soap = fn (?string $min, ?string $max, ?string $typical = null): array => ['min' => $min, 'max' => $max, 'typical' => $typical];
        $codex = fn (?string $min, ?string $max): array => ['min' => $min, 'max' => $max];

        return [
            // Identical ranges: nothing sticks out on either side.
            'identical' => [$soap('248', '265'), $codex('248', '265'), SoapCodexVerdict::Consistent],
            // 250..260 lies wholly inside 248..265.
            'inside' => [$soap('250', '260'), $codex('248', '265'), SoapCodexVerdict::Consistent],
            // 240..260 starts 8 below Codex's 248 but shares 248..260 with it.
            'overlaps below' => [$soap('240', '260'), $codex('248', '265'), SoapCodexVerdict::Partial],
            'overlaps above' => [$soap('255', '270'), $codex('248', '265'), SoapCodexVerdict::Partial],
            // 266..270 starts just above Codex's 265: no value is in both.
            'above' => [$soap('266', '270'), $codex('248', '265'), SoapCodexVerdict::Conflict],
            'below' => [$soap('230', '247.9'), $codex('248', '265'), SoapCodexVerdict::Conflict],
            // A bound is inclusive: soap 265..270 and Codex 248..265 share exactly 265.
            'touching at the bound' => [$soap('265', '270'), $codex('248', '265'), SoapCodexVerdict::Partial],
            // A single typical value is a point: 199 is in 190..202, 205 is not, 202 is the last value in.
            'typical inside' => [$soap(null, null, '199'), $codex('190', '202'), SoapCodexVerdict::Consistent],
            'typical outside' => [$soap(null, null, '205'), $codex('190', '202'), SoapCodexVerdict::Conflict],
            'typical on the bound' => [$soap(null, null, '202'), $codex('190', '202'), SoapCodexVerdict::Consistent],
            // Codex with only a minimum of 10: soap 12..15 is inside, 5..8 is wholly below, 8..12 straddles.
            'codex open above, inside' => [$soap('12', '15'), $codex('10', null), SoapCodexVerdict::Consistent],
            'codex open above, below' => [$soap('5', '8'), $codex('10', null), SoapCodexVerdict::Conflict],
            'codex open above, straddling' => [$soap('8', '12'), $codex('10', null), SoapCodexVerdict::Partial],
            // Soap with a minimum only is open above: it can never be called inside a Codex range that has a maximum.
            'soap open above vs bounded codex' => [$soap('200', null), $codex('195', '210'), SoapCodexVerdict::Partial],
            'soap open above vs codex open above' => [$soap('200', null), $codex('195', null), SoapCodexVerdict::Consistent],
            // Decimal text compares exactly: 0.10 equals 0.1, and 9.5 is below 10 (not above, as a text comparison would say).
            'decimals are numbers' => [$soap('0.10', '0.20'), $codex('0.1', '0.2'), SoapCodexVerdict::Consistent],
            'text order is not number order' => [$soap('9.5', '9.9'), $codex('10', '20'), SoapCodexVerdict::Conflict],
            // A Codex row with no range at all (the cell could not be read) compares nothing.
            'codex without a range' => [$soap('1', '2'), $codex(null, null), SoapCodexVerdict::NoCodex],
        ];
    }

    /**
     * @param  array{min: string|null, max: string|null, typical: string|null}  $soap
     * @param  array{min: string|null, max: string|null}  $codex
     */
    #[DataProvider('cases')]
    public function test_the_verdict_of_two_ranges(array $soap, array $codex, SoapCodexVerdict $expected): void
    {
        $this->assertSame($expected, (new SoapCodexComparator)->compare($soap, $codex));
    }

    public function test_the_verdicts_are_ordered_by_how_much_they_need_a_look(): void
    {
        $order = [SoapCodexVerdict::Conflict, SoapCodexVerdict::Partial, SoapCodexVerdict::Consistent, SoapCodexVerdict::NoCodex];

        $this->assertSame([3, 2, 1, 0], array_map(fn (SoapCodexVerdict $verdict): int => $verdict->severity(), $order));
    }
}
