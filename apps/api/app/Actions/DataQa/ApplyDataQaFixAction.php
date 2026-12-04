<?php

namespace App\Actions\DataQa;

use App\Enums\DataQa\DataQaFixKind;
use App\Exceptions\Domain\DataQaException;
use App\Models\DataQaFinding;
use App\Models\Price;
use App\Models\PropertyValue;
use App\Services\Material\MaterialCompositionService;
use App\Services\Material\PriceService;
use App\Services\Material\PropertyValueService;

/**
 * Applies the one fix a finding proposes, only after a person accepted it, and only through the service that owns the table (property values,
 * prices, composition flags): provenance, confidence and the audit trail behave as for any edit made on the material page. Returns what was
 * changed, for the decision record; null when the finding proposes no fix.
 */
final class ApplyDataQaFixAction
{
    public function __construct(
        private readonly PropertyValueService $propertyValues,
        private readonly PriceService $prices,
        private readonly MaterialCompositionService $compositions,
    ) {}

    /**
     * @return array<string, mixed>|null
     *
     * @throws DataQaException When the row the fix would change is gone or is not this material's.
     */
    public function __invoke(DataQaFinding $finding): ?array
    {
        $fix = $finding->fix;
        if ($fix === null) {
            return null;
        }

        $finding->loadMissing('material');

        return match (DataQaFixKind::from($fix['kind'])) {
            DataQaFixKind::RemovePropertyValue => $this->removePropertyValue($finding, (string) $fix['propertyValueId']),
            DataQaFixKind::RemovePrice => $this->removePrice($finding, (string) $fix['priceId']),
            DataQaFixKind::MarkCompositionIncomplete => $this->markIncomplete($finding),
        };
    }

    /** @return array<string, mixed> */
    private function removePropertyValue(DataQaFinding $finding, string $id): array
    {
        $row = PropertyValue::query()->whereKey($id)->where('entity_type', 'trade_material')->where('entity_id', $finding->trade_material_id)->first()
            ?? throw DataQaException::fixTargetMissing();
        $removed = ['kind' => DataQaFixKind::RemovePropertyValue->value, 'propertyValueId' => $id, 'property' => $row->property, 'value' => $row->value, 'min' => $row->min, 'max' => $row->max, 'unit' => $row->unit];
        $this->propertyValues->remove($row);

        return $removed;
    }

    /** @return array<string, mixed> */
    private function removePrice(DataQaFinding $finding, string $id): array
    {
        $row = Price::query()->whereKey($id)->where('trade_material_id', $finding->trade_material_id)->first() ?? throw DataQaException::fixTargetMissing();
        $removed = ['kind' => DataQaFixKind::RemovePrice->value, 'priceId' => $id, 'amount' => $row->amount, 'currency' => $row->currency, 'quotedOn' => $row->quoted_on->toDateString()];
        $this->prices->remove($row);

        return $removed;
    }

    /** @return array<string, mixed> */
    private function markIncomplete(DataQaFinding $finding): array
    {
        $this->compositions->setFlags($finding->material, ['composition_complete' => false]);

        return ['kind' => DataQaFixKind::MarkCompositionIncomplete->value, 'materialId' => $finding->trade_material_id, 'compositionComplete' => false];
    }
}
