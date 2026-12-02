<?php

namespace App\Services\Assistant\Tools;

use App\Enums\Assistant\AssistantDataCategory;
use App\Exceptions\Domain\EngineException;
use App\Models\Shipment;
use App\Services\Landed\DeliveredCostService;
use App\Services\Landed\ShipmentCostService;
use App\Support\Assistant\AssistantTool;
use App\Support\Assistant\Concerns\BuildsToolAnswers;
use App\Support\Assistant\ToolContext;

/**
 * The delivered cost per kg of materials (G-07, G-08), all of it worked out by the engine, never here:
 *  - `shipmentId`: the engine's landed-cost report of one recorded shipment (invoice + freight, duty, clearance and the other charges shared
 *    by each charge's own basis + input VAT per the tax matrix), the delivered unit cost of every line with the share each charge put on it;
 *  - `materialIds`: the newest usable price quote of each material (the figure the formula editor costs with) and, next to it, the delivered
 *    cost per kg of the material's newest COMPLETE shipment. The two are never merged: the quote is the default price and the delivered cost
 *    is shown beside it, so the model can say which is which.
 * A figure the shipment lacks (dated rate, duty rate, VAT recovery decision ...) comes back in `missing`, never as zero.
 */
final class LandedCostTool implements AssistantTool
{
    use BuildsToolAnswers;

    /** Most materials one call answers (validated here: a strict schema cannot carry maxItems). */
    private const MAX_MATERIALS = 10;

    public function __construct(
        private readonly CalculateFormulaTool $costing,
        private readonly ShipmentCostService $shipments,
        private readonly DeliveredCostService $delivered,
    ) {}

    public function name(): string
    {
        return 'landed_cost';
    }

    public function description(): string
    {
        return 'Deterministic engine: the landed (delivered) cost per kg in EGP. Give shipmentId to get the delivered unit cost of every material of one recorded shipment (invoice + freight, duty, clearance and the other charges, each shared by its own basis, + input VAT that is not recovered), with the share of every charge and the source and confidence. Give materialIds (up to 10) to get each material\'s newest stored price quote and, beside it, its delivered cost from the newest complete shipment (null when it has none). A figure the shipment lacks, such as the dated exchange rate or a duty rate, is reported in missing, never as zero. The stored quote is the default price; the delivered cost is shown beside it, never replaces it.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'shipmentId' => ['type' => 'string', 'description' => 'Id of a recorded shipment to work the landed cost of.'],
                'materialIds' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Ids of the trade materials to price.'],
            ],
            'required' => [],
            'additionalProperties' => false,
        ];
    }

    public function dataCategories(array $input): array
    {
        return [AssistantDataCategory::FormulaCost];
    }

    public function __invoke(array $input, ToolContext $context): array
    {
        $valid = $this->validated($input, [
            'shipmentId' => ['nullable', 'uuid'],
            'materialIds' => ['nullable', 'array', 'max:'.self::MAX_MATERIALS],
            'materialIds.*' => ['uuid'],
        ]);

        $shipmentId = $valid['shipmentId'] ?? null;
        $materialIds = array_values(array_unique($valid['materialIds'] ?? []));
        if ($shipmentId === null && $materialIds === []) {
            return $this->missing([['property' => 'input', 'reason' => 'landed_cost.nothing_asked']]);
        }

        $data = [];
        $missing = [];
        $warnings = [];

        if ($shipmentId !== null) {
            [$data['shipment'], $shipmentMissing, $warnings] = $this->shipment($shipmentId);
            $missing = [...$missing, ...$shipmentMissing];
        }
        if ($materialIds !== []) {
            [$data['materials'], $materialMissing, $materialWarnings] = $this->materials($materialIds, $context);
            $missing = [...$missing, ...$materialMissing];
            $warnings = [...$warnings, ...$materialWarnings];
        }

        return $missing === [] ? $this->answer($data, $warnings) : $this->missing($missing, $data, $warnings);
    }

    /**
     * @return array{0: array<string, mixed>|null, 1: list<array<string, mixed>>, 2: list<string>}
     */
    private function shipment(string $id): array
    {
        $shipment = Shipment::query()->with(['lines.tradeMaterial', 'charges'])->find($id);
        if ($shipment === null) {
            return [null, [['property' => 'shipment', 'reason' => 'landed_cost.shipment_not_found']], []];
        }
        if ($shipment->lines->isEmpty()) {
            return [$this->shipmentHeader($shipment, []), [['property' => 'lines', 'reason' => 'landed.no_lines']], []];
        }

        try {
            $report = $this->shipments->report($shipment);
        } catch (EngineException) {
            return [$this->shipmentHeader($shipment, []), [['property' => 'engine', 'reason' => 'landed_cost.engine_unavailable']], []];
        }

        $names = $shipment->lines->mapWithKeys(fn ($line): array => [(string) $line->getKey() => $line->tradeMaterial->trade_name])->all();
        $lines = array_map(fn (array $line): array => [
            'materialId' => $line['materialId'],
            'material' => $names[$line['lineId']] ?? null,
            'quantityKg' => $line['quantityKg'],
            'invoiceValueEgp' => $line['invoiceValueEgp'],
            'chargesEgp' => $line['chargesEgp'],
            'vatEgp' => $line['vatEgp'],
            'exVatUnitCostEgpPerKg' => $line['exVatUnitCostPerKg']['value'] ?? null,
            'deliveredUnitCostEgpPerKg' => $line['deliveredUnitCostPerKg']['value'] ?? null,
            'confidence' => $line['confidence'],
            'shares' => array_map(fn (array $share): array => [
                'type' => $share['type'],
                'basis' => $share['basis'],
                'amountEgp' => $share['amountEgp'],
            ], $line['shares']),
        ], $report['lines']);

        $data = $this->shipmentHeader($shipment, $lines) + [
            'charges' => array_map(fn (array $charge): array => [
                'type' => $charge['type'],
                'basis' => $charge['basis'],
                'currency' => $charge['currency'],
                'amount' => $charge['amount'],
                'amountEgp' => $charge['amountEgp'],
            ], $report['charges']),
            'vat' => $report['vat'],
            'totals' => $report['totals'],
            'inputHash' => $report['inputHash'],
            'outputHash' => $report['outputHash'],
        ];

        return [$data, $this->plainGaps(array_values($report['missing'])), array_values($report['warnings'])];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, mixed>
     */
    private function shipmentHeader(Shipment $shipment, array $lines): array
    {
        return [
            'shipmentId' => (string) $shipment->getKey(),
            'reference' => $shipment->reference,
            'shipmentDate' => $shipment->shipment_date->toDateString(),
            'currency' => $shipment->currency,
            'lines' => $lines,
        ];
    }

    /**
     * @param  list<string>  $materialIds
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>, 2: list<string>}
     */
    private function materials(array $materialIds, ToolContext $context): array
    {
        try {
            $deliveredQuotes = $this->delivered->quotesFor($materialIds);
        } catch (EngineException) {
            $deliveredQuotes = [];
        }

        $rows = [];
        $missing = [];
        $quoteOnly = false;
        foreach ($materialIds as $materialId) {
            $answer = ($this->costing)(['lines' => [['materialId' => $materialId, 'percentWW' => '100']]], $context);
            $line = $answer['data']['lines'][0] ?? null;
            $newest = ($deliveredQuotes[$materialId] ?? [])[0] ?? null;
            $quoteOnly = $quoteOnly || $newest === null;
            $rows[] = [
                'materialId' => $materialId,
                'material' => $line['material'] ?? null,
                'priceEgpPerKg' => $answer['ok'] ? ($line['priceEgpPerKg'] ?? null) : null,
                'quote' => $answer['ok'] ? ($line['quote'] ?? null) : null,
                'deliveredCostEgpPerKg' => $newest['amount'] ?? null,
                'delivered' => $newest === null ? null : [
                    'shipmentId' => $newest['shipment']['id'],
                    'shipment' => $newest['shipment']['reference'],
                    'shipmentDate' => $newest['quoted_on'],
                    'confidence' => $newest['confidence'],
                ],
            ];
            if (! $answer['ok']) {
                $missing = [...$missing, ...($answer['missing'] === [] ? [['materialId' => $materialId, 'property' => 'price', 'reason' => 'price.no_quote']] : $answer['missing'])];
            }
        }

        return [$rows, $missing, $quoteOnly ? ['landed_cost.quote_only'] : []];
    }
}
