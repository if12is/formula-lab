<?php

namespace App\Enums\Crypto;

/** Which way the stored copies are rewritten: sealed with the tenant key, or opened back to plain values (needs the same key). */
enum StoredCopiesDirection: string
{
    case Seal = 'seal';
    case Open = 'open';

    public function label(): string
    {
        return __('crypto.direction.'.$this->value);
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
