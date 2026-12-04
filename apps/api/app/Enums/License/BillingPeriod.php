<?php

namespace App\Enums\License;

/** How often a plan is paid for (config/plans.php `prices` is keyed by these values). */
enum BillingPeriod: string
{
    case Monthly = 'monthly';
    case Annual = 'annual';

    public function label(): string
    {
        return __('license.billing.'.$this->value);
    }

    /** How many monthly payments one year of this period replaces: 12 months for annual, 1 for monthly. */
    public function months(): int
    {
        return match ($this) {
            self::Monthly => 1,
            self::Annual => 12,
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $case): array => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }
}
