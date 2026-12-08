<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** Whether a person (or Claude, self-reviewed) has checked a registry row against its source: pending until then. */
enum DataVerification: string
{
    use HasOptions;

    case Pending = 'pending';
    /** Checked by Claude against the source it opened and accepted by the owner for now (owner decision 2026-12-07): not a chemist's or accountant's signature. */
    case SelfReviewed = 'self_reviewed';
    case Verified = 'verified';

    public function label(): string
    {
        return __("families.data_verification.{$this->value}");
    }
}
