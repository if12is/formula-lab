<?php

namespace App\Support\License;

use App\Enums\License\LicenseStatus;

/** The result of verifying a license file: a status, and the claims whenever the signature itself was good (an expired license still shows what it was). */
final readonly class LicenseCheck
{
    public function __construct(public LicenseStatus $status, public ?License $license = null) {}

    public function isValid(): bool
    {
        return $this->status === LicenseStatus::Valid;
    }

    /** @return array{status: string, label: string, valid: bool, license: array<string, mixed>|null} */
    public function toArray(): array
    {
        return [
            'status' => $this->status->value,
            'label' => $this->status->label(),
            'valid' => $this->isValid(),
            'license' => $this->license?->toArray(),
        ];
    }
}
