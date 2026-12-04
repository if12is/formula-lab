<?php

namespace App\Support\License;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Plan price arithmetic on exact decimal strings (brick/math, no floats), so the screen never computes a figure itself:
 * what an annual payment saves against twelve monthly payments, and how much one price sits below another.
 * A price that is not a plain non-negative decimal string (null, "", "abc") gives null, never 0.
 */
final class PlanPricing
{
    /** Decimals kept in a percentage (16.667). */
    private const PERCENT_SCALE = 3;

    private const MONTHS_PER_YEAR = 12;

    /**
     * Null when a price is missing or the twelve-month total is 0 (a free plan saves nothing and has no percentage).
     *
     * @return array{twelve_months: string, annual: string, saving: string, saving_percent: string}|null
     */
    public function annualSaving(?string $monthly, ?string $annual): ?array
    {
        $month = $this->decimal($monthly);
        $year = $this->decimal($annual);
        if ($month === null || $year === null) {
            return null;
        }

        $twelveMonths = $month->multipliedBy(self::MONTHS_PER_YEAR);
        if ($twelveMonths->isZero()) {
            return null;
        }

        $saving = $twelveMonths->minus($year);

        return [
            'twelve_months' => $this->text($twelveMonths),
            'annual' => $this->text($year),
            'saving' => $this->text($saving),
            'saving_percent' => $this->percent($saving, $twelveMonths),
        ];
    }

    /**
     * How far `ours` is below `reference` (negative = above): the difference and the percentage of the reference.
     *
     * @return array{difference: string, percent: string}|null
     */
    public function below(?string $ours, ?string $reference): ?array
    {
        $own = $this->decimal($ours);
        $other = $this->decimal($reference);
        if ($own === null || $other === null || $other->isZero()) {
            return null;
        }

        $difference = $other->minus($own);

        return ['difference' => $this->text($difference), 'percent' => $this->percent($difference, $other)];
    }

    private function percent(BigDecimal $part, BigDecimal $whole): string
    {
        return $this->text($part->multipliedBy(100)->dividedBy($whole, self::PERCENT_SCALE, RoundingMode::HalfEven));
    }

    private function decimal(?string $value): ?BigDecimal
    {
        if ($value === null || preg_match('/^\d+(\.\d+)?$/', $value) !== 1) {
            return null;
        }

        return BigDecimal::of($value);
    }

    /** Plain decimal text without trailing zeros ("2388", "16.667", "-5"). */
    private function text(BigDecimal $value): string
    {
        $text = (string) $value;

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }
}
