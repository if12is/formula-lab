<?php

namespace App\Services\Landed;

use App\Exceptions\Domain\EngineException;
use App\Models\Shipment;
use App\Models\ShipmentCharge;
use App\Models\ShipmentLine;
use App\Models\Source;
use App\Support\Engine\EngineRunner;
use App\Support\Engine\GapText;

/**
 * The landed-cost preview of a shipment (G-07, G-08): the delivered unit cost of each material, the share of every charge it carries, the
 * input VAT and the gaps, all worked out by the engine (buildLandedCost). This class only loads the shipment with its sources and words
 * the answer for the screen; it allocates, converts, adds and rounds nothing. A figure the shipment lacks comes back in `missing`, never as a zero.
 */
final class ShipmentCostService
{
    /** The lang group that names what a gap is about (quantity, price, fx, tax, charge ...). */
    private const GAP_SUBJECTS = 'landed.gap_subjects';

    /** Shipments sent to the engine in one Node process. */
    private const BATCH = 25;

    /** @var array<string, array<string, mixed>> The engine's answer per shipment id and state, for the rest of the request. */
    private array $memo = [];

    public function __construct(
        private EngineRunner $engine,
        private ShipmentEngineInput $input,
    ) {}

    /**
     * The engine's own report of the saved shipment.
     *
     * @return array<string, mixed>
     *
     * @throws EngineException When the engine cannot answer.
     */
    public function report(Shipment $shipment): array
    {
        return $this->reports([$shipment])[(string) $shipment->getKey()];
    }

    /**
     * The engine's reports of several shipments, worked out in one Node process (not one each), keyed by shipment id. A shipment already
     * answered in this request, in the same state, is not sent again.
     *
     * @param  iterable<Shipment>  $shipments
     * @return array<string, array<string, mixed>>
     *
     * @throws EngineException When the engine cannot answer.
     */
    public function reports(iterable $shipments): array
    {
        $keys = [];
        $pending = [];
        foreach ($shipments as $shipment) {
            $payload = $this->input->build($shipment);
            $keys[(string) $shipment->getKey()] = $key = $shipment->getKey().'|'.md5((string) json_encode($payload));
            if (! isset($this->memo[$key])) {
                $pending[$key] = $payload;
            }
        }

        foreach (array_chunk($pending, self::BATCH, true) as $batch) {
            foreach (array_combine(array_keys($batch), $this->engine->runLines('landed-cost', array_values($batch))) as $key => $report) {
                $this->memo[$key] = $report;
            }
        }

        return array_map(fn (string $key): array => $this->memo[$key], $keys);
    }

    /**
     * The answer the editor shows.
     *
     * @return array<string, mixed>
     *
     * @throws EngineException When the engine cannot answer.
     */
    public function preview(Shipment $shipment): array
    {
        $shipment->loadMissing(['lines.tradeMaterial', 'lines.source', 'lines.dutySource', 'charges', 'source', 'fxSource']);

        if ($shipment->lines->isEmpty()) {
            return ['ok' => false, 'empty' => true, 'lines' => [], 'charges' => [], 'vat' => null, 'totals' => null, 'missing' => [], 'warnings' => [], 'entities' => [], 'sources' => [], 'hashes' => null];
        }

        $report = $this->report($shipment);
        $names = $shipment->lines->mapWithKeys(fn (ShipmentLine $line): array => [(string) $line->trade_material_id => $line->tradeMaterial->trade_name])->all();
        $lineNames = $shipment->lines->mapWithKeys(fn (ShipmentLine $line): array => [(string) $line->getKey() => $line->tradeMaterial->trade_name])->all();
        $chargeLabels = $shipment->charges->mapWithKeys(fn (ShipmentCharge $charge): array => [(string) $charge->getKey() => $charge->type->label()])->all();

        return [
            'ok' => $report['ok'],
            'empty' => false,
            'lines' => array_map(fn (array $line): array => [
                'line_id' => $line['lineId'],
                'material' => $lineNames[$line['lineId']] ?? $line['materialId'],
                'quantity_kg' => $line['quantityKg'],
                'invoice_value' => $line['invoiceValue'],
                'invoice_value_egp' => $line['invoiceValueEgp'],
                'charges_egp' => $line['chargesEgp'],
                'vat_egp' => $line['vatEgp'],
                'ex_vat_value_egp' => $line['exVatValueEgp'],
                'delivered_value_egp' => $line['deliveredValueEgp'],
                'ex_vat_unit_cost' => $line['exVatUnitCostPerKg'],
                'delivered_unit_cost' => $line['deliveredUnitCostPerKg'],
                'confidence' => $line['confidence'],
                'shares' => array_map(fn (array $share): array => [
                    'charge_id' => $share['chargeId'],
                    'label' => $chargeLabels[$share['chargeId']] ?? $share['type'],
                    'basis' => $share['basis'],
                    'mode' => $share['mode'],
                    'amount' => $share['amount'],
                    'currency' => $share['currency'],
                    'amount_egp' => $share['amountEgp'],
                ], $line['shares']),
            ], $report['lines']),
            'charges' => array_map(fn (array $charge): array => [
                'charge_id' => $charge['chargeId'],
                'label' => $chargeLabels[$charge['chargeId']] ?? $charge['type'],
                'basis' => $charge['basis'],
                'mode' => $charge['mode'],
                'currency' => $charge['currency'],
                'amount' => $charge['amount'],
                'amount_egp' => $charge['amountEgp'],
            ], $report['charges']),
            'vat' => $report['vat'],
            'totals' => $report['totals'],
            'missing' => GapText::all(array_values($report['missing']), $names, self::GAP_SUBJECTS),
            'warnings' => array_values($report['warnings']),
            'entities' => array_map(fn (string $name): array => ['label' => $name], $names),
            'sources' => $this->sources($report),
            'hashes' => ['input' => $report['inputHash'], 'output' => $report['outputHash']],
        ];
    }

    /**
     * The titles of every source a leaf of the trace cites (the shipment's document, the dated exchange rate, the tax regime ...), found by
     * walking the engine's answer for `sourceId`, so a leaf is always opened to a name and never to a bare id.
     *
     * @param  array<string, mixed>  $report
     * @return array<string, array{title: string}>
     */
    private function sources(array $report): array
    {
        $ids = [];
        array_walk_recursive($report, function (mixed $value, string|int $key) use (&$ids): void {
            if ($key === 'sourceId' && is_string($value) && $value !== '') {
                $ids[$value] = true;
            }
        });

        return Source::query()->whereIn('id', array_keys($ids))->pluck('title', 'id')
            ->map(fn (string $title): array => ['title' => $title])->all();
    }
}
