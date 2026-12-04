<?php

namespace Tests\Unit;

use App\Support\License\PlanPricing;
use PHPUnit\Framework\TestCase;

/** W-01: plan price arithmetic on exact decimals. Every expected figure below is worked out by hand in the comment above it. */
class PlanPricingTest extends TestCase
{
    public function test_professional_annual_saves_398_which_is_16_667_percent(): void
    {
        // 199 * 12 = 2388; 2388 - 1990 = 398; 398 * 100 / 2388 = 16.6666... -> 16.667
        $this->assertSame(
            ['twelve_months' => '2388', 'annual' => '1990', 'saving' => '398', 'saving_percent' => '16.667'],
            (new PlanPricing)->annualSaving('199', '1990'),
        );
    }

    public function test_factory_annual_saves_798_which_is_16_667_percent(): void
    {
        // 399 * 12 = 4788; 4788 - 3990 = 798; 798 * 100 / 4788 = 16.6666... -> 16.667
        $this->assertSame(
            ['twelve_months' => '4788', 'annual' => '3990', 'saving' => '798', 'saving_percent' => '16.667'],
            (new PlanPricing)->annualSaving('399', '3990'),
        );
    }

    public function test_an_annual_price_above_twelve_months_gives_a_negative_saving_and_an_equal_one_gives_zero(): void
    {
        // 10 * 12 = 120; 120 - 130 = -10; -1000 / 120 = -8.3333 -> -8.333
        $this->assertSame('-10', (new PlanPricing)->annualSaving('10', '130')['saving']);
        $this->assertSame('-8.333', (new PlanPricing)->annualSaving('10', '130')['saving_percent']);
        // 100 * 12 = 1200 = annual: saving 0, 0%
        $this->assertSame(['twelve_months' => '1200', 'annual' => '1200', 'saving' => '0', 'saving_percent' => '0'], (new PlanPricing)->annualSaving('100', '1200'));
    }

    public function test_decimal_prices_stay_exact(): void
    {
        // 0.1 * 12 = 1.2; 1.2 - 1.1 = 0.1; 0.1 * 100 / 1.2 = 8.3333 -> 8.333 (a float would give 0.09999999999999987 for the saving)
        $this->assertSame('0.1', (new PlanPricing)->annualSaving('0.1', '1.1')['saving']);
        $this->assertSame('8.333', (new PlanPricing)->annualSaving('0.1', '1.1')['saving_percent']);
    }

    public function test_a_missing_or_malformed_price_or_a_free_plan_gives_null_never_zero(): void
    {
        $pricing = new PlanPricing;
        $this->assertNull($pricing->annualSaving(null, '1990'));
        $this->assertNull($pricing->annualSaving('199', null));
        $this->assertNull($pricing->annualSaving('abc', '1990'));
        $this->assertNull($pricing->annualSaving('-199', '1990'));
        $this->assertNull($pricing->annualSaving('0', '0'));
        $this->assertNull($pricing->below('199', null));
        $this->assertNull($pricing->below('199', '0'));
    }

    public function test_the_competitor_comparisons_quoted_in_the_pricing_spec(): void
    {
        $pricing = new PlanPricing;
        // monthly: 249 - 199 = 50; 5000 / 249 = 20.0803 -> 20.08
        $this->assertSame(['difference' => '50', 'percent' => '20.08'], $pricing->below('199', '249'));
        // annual discounted: 2249 - 1990 = 259; 25900 / 2249 = 11.5162 -> 11.516
        $this->assertSame(['difference' => '259', 'percent' => '11.516'], $pricing->below('1990', '2249'));
        // annual list: 2988 - 1990 = 998; 99800 / 2988 = 33.4003 -> 33.4
        $this->assertSame(['difference' => '998', 'percent' => '33.4'], $pricing->below('1990', '2988'));
        // above the reference is negative: 10 vs 8 -> -2; -200 / 8 = -25
        $this->assertSame(['difference' => '-2', 'percent' => '-25'], $pricing->below('10', '8'));
    }
}
