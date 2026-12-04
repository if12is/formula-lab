<?php

namespace App\Support\DTOs;

use App\Enums\Confidence;
use App\Enums\Quality\DataQualityCalc;
use App\Enums\Quality\UsageStatus;
use App\Enums\Quality\UsageValueKind;

/**
 * One value a real calculation read (X-01): which calculation, what it was about, the value and the level it carried. Built by the usage
 * sources, written as a data_quality_uses row. A value found without a recorded level is `unknown`; a value needed and not found is `missing`
 * with the reason (a lang key), and neither ever has a level.
 */
final readonly class ValueUse
{
    private function __construct(
        public DataQualityCalc $calc,
        public string $family,
        public ?string $formulaId,
        public string $subjectLabel,
        public UsageValueKind $valueKind,
        public ?string $entityLabel,
        public ?string $property,
        public ?string $sourceTitle,
        public ?Confidence $confidence,
        public UsageStatus $status,
        public ?string $reason,
        public ?string $fixUrl,
    ) {}

    /** A value that was used, with the level it carried (null when nothing records one: then it is `unknown`). */
    public static function used(DataQualityCalc $calc, string $family, ?string $formulaId, string $subjectLabel, UsageValueKind $kind, ?string $entityLabel, ?string $property, ?string $sourceTitle, ?Confidence $confidence, ?string $fixUrl): self
    {
        return new self($calc, $family, $formulaId, $subjectLabel, $kind, $entityLabel, $property, $sourceTitle, $confidence, $confidence === null ? UsageStatus::Unknown : UsageStatus::Known, null, $fixUrl);
    }

    /** A value the calculation needed and did not find. */
    public static function gap(DataQualityCalc $calc, string $family, ?string $formulaId, string $subjectLabel, UsageValueKind $kind, ?string $entityLabel, ?string $property, string $reason, ?string $fixUrl): self
    {
        return new self($calc, $family, $formulaId, $subjectLabel, $kind, $entityLabel, $property, null, null, UsageStatus::Missing, $reason, $fixUrl);
    }

    /** @return array<string, mixed> The attributes of the data_quality_uses row (without the run). */
    public function toArray(): array
    {
        return [
            'calc' => $this->calc->value,
            'family' => $this->family,
            'formula_id' => $this->formulaId,
            'subject_label' => $this->subjectLabel,
            'value_kind' => $this->valueKind->value,
            'entity_label' => $this->entityLabel,
            'property' => $this->property,
            'source_title' => $this->sourceTitle,
            'confidence' => $this->confidence?->value,
            'status' => $this->status->value,
            'reason' => $this->reason,
            'fix_url' => $this->fixUrl,
        ];
    }
}
