<?php

namespace App\Enums\License;

/** The outcome of checking a license file: valid, or the one reason it is not. */
enum LicenseStatus: string
{
    case Valid = 'valid';
    case Missing = 'missing';
    case NoPublicKey = 'no_public_key';
    case Unreadable = 'unreadable';
    case BadSignature = 'bad_signature';
    case UnknownPlan = 'unknown_plan';
    case NotYetValid = 'not_yet_valid';
    case Expired = 'expired';
    case WrongTenant = 'wrong_tenant';
    case WrongDevice = 'wrong_device';
    case ClockRolledBack = 'clock_rolled_back';

    public function label(): string
    {
        return __('license.status.'.$this->value);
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
