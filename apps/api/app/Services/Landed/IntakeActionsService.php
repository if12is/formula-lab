<?php

namespace App\Services\Landed;

use App\Actions\Landed\CreateDraftShipmentFromPurchaseAction;
use App\Actions\Landed\LinkPurchaseLineCoaAction;
use App\Enums\Coa\CoaExtractionStatus;
use App\Exceptions\Domain\IntakeException;
use App\Models\CoaExtraction;
use App\Models\CoaLotLink;
use App\Models\SanadPurchaseLine;
use App\Models\Shipment;
use App\Models\TradeMaterial;
use App\Support\Currencies;
use Illuminate\Support\Facades\DB;

/**
 * S-11, the two things a person does from the intake screen: link a certificate of analysis to a received line (a recorded, append-only decision) and
 * make the DRAFT of a shipment for a purchase. Both are explicit human actions; neither is ever done by the system on its own.
 */
final class IntakeActionsService
{
    /** How many certificates the selector offers at most. */
    public const OPTIONS_LIMIT = 20;

    public function __construct(
        private readonly LinkPurchaseLineCoaAction $link,
        private readonly CreateDraftShipmentFromPurchaseAction $draft,
    ) {}

    /**
     * The certificates a person may pick for the line: those of the line's own trade material, found by file name, lot or supplier, newest first.
     *
     * @return list<array{value: string, label: string, description: string}>|null Null when the line is not in the cache.
     */
    public function options(string $lineUuid, string $search): ?array
    {
        $line = SanadPurchaseLine::query()->find($lineUuid);
        if ($line === null) {
            return null;
        }
        $material = $this->materialOf($line);
        if ($material === null) {
            return [];
        }
        $needle = '%'.mb_strtolower(trim($search)).'%';

        return CoaExtraction::query()->where('trade_material_id', $material->getKey())
            ->when(trim($search) !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->whereRaw('lower(file_name) like ?', [$needle])->orWhereRaw('lower(coalesce(lot_no, \'\')) like ?', [$needle])->orWhereRaw('lower(coalesce(supplier, \'\')) like ?', [$needle])))
            ->orderByDesc('created_at')->orderBy('id')->limit(self::OPTIONS_LIMIT)->get()
            ->map(fn (CoaExtraction $coa): array => [
                'value' => (string) $coa->getKey(),
                'label' => trim($coa->file_name.' · '.($coa->lot_no ?? __('landed.intake.link.no_lot_read'))),
                'description' => implode(' · ', array_filter([$this->status($coa)->label(), $coa->document_date?->toDateString(), $coa->supplier])),
            ])->all();
    }

    /**
     * @throws IntakeException When the line's product is not linked to a material or the certificate belongs to another material.
     */
    public function linkCertificate(string $lineUuid, string $coaId, string $reason, ?int $userId): ?CoaLotLink
    {
        $line = SanadPurchaseLine::query()->find($lineUuid);
        if ($line === null) {
            return null;
        }
        $material = $this->materialOf($line) ?? throw IntakeException::lineNotLinkedToMaterial();
        $coa = CoaExtraction::query()->findOrFail($coaId);
        if ($coa->trade_material_id !== $material->getKey()) {
            throw IntakeException::certificateOfAnotherMaterial();
        }

        return ($this->link)($line, $coa, $reason, $userId);
    }

    /**
     * @throws IntakeException When a shipment is already recorded for the purchase or its currency is not one the shipments support.
     */
    public function draftShipment(string $purchaseUuid): ?Shipment
    {
        return DB::transaction(function () use ($purchaseUuid): ?Shipment {
            $first = SanadPurchaseLine::query()->where('sanad_purchase_uuid', $purchaseUuid)->orderBy('sanad_uuid')->first();
            if ($first === null) {
                return null;
            }
            $existing = Shipment::query()->where('sanad_purchase_uuid', $purchaseUuid)->orderBy('created_at')->first();
            if ($existing !== null) {
                throw IntakeException::shipmentAlreadyRecorded($existing->reference);
            }
            if (! in_array((string) $first->currency, Currencies::codes(), true)) {
                throw IntakeException::currencyNotSupported((string) $first->currency);
            }

            return ($this->draft)($first);
        });
    }

    private function materialOf(SanadPurchaseLine $line): ?TradeMaterial
    {
        return TradeMaterial::query()->where('sanad_product_uuid', $line->sanad_product_uuid)->orderBy('trade_name')->orderBy('id')->first();
    }

    private function status(CoaExtraction $coa): CoaExtractionStatus
    {
        return $coa->events()->reorder()->orderByDesc('id')->first()?->status ?? CoaExtractionStatus::Extracted;
    }
}
