<?php

namespace App\Enums\ReferenceData;

use App\Enums\Concerns\HasOptions;

/** The three read-only screens of the reference data (one tab each). */
enum ReferenceView: string
{
    use HasOptions;

    case Cosing = 'cosing';
    case Ifra = 'ifra';
    case Categories = 'categories';

    /** @return list<ReferenceDataset> The imports that feed this screen. */
    public function datasets(): array
    {
        return match ($this) {
            self::Cosing => [ReferenceDataset::CosingAnnexII, ReferenceDataset::CosingAnnexIII, ReferenceDataset::CosingAnnexIV, ReferenceDataset::CosingAnnexV, ReferenceDataset::CosingAnnexVI],
            self::Ifra => [ReferenceDataset::IfraStandards],
            self::Categories => [ReferenceDataset::IfraCategories],
        };
    }

    /** The licence entry of config/reference_data.php this screen falls under. */
    public function licenceKey(): string
    {
        return $this === self::Cosing ? 'cosing' : 'ifra';
    }
}
