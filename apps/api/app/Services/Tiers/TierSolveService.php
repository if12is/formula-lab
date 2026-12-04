<?php

namespace App\Services\Tiers;

use App\Enums\Landed\PriceBasis;
use App\Enums\ProductTier;
use App\Models\Formula;
use App\Models\Source;
use App\Models\TierProfile;
use App\Services\Material\SourceService;
use App\Services\Tax\TaxRegimeService;
use App\Support\DecimalNormalizer;
use App\Support\Engine\EngineRunner;
use App\Support\Engine\GapText;

/**
 * S-05: asks the optimizer (packages/optimizer, through EngineRunner) for the cheapest formula that meets a tier's profile, with what the
 * answer depends on: the constraints that bind, the effect of a price change of each material of the formula, and the target price
 * walked back to a maximum cost. PHP gathers what the optimizer reads (the profile, the materials with their quotes, the product's tax)
 * and words what it says (its message keys become Arabic or English text); it never decides a percentage, a cost or a limit.
 */
final class TierSolveService
{
    public function __construct(
        private readonly EngineRunner $engine,
        private readonly TierProfileService $profiles,
        private readonly OfferedMaterialService $offeredMaterials,
        private readonly TaxRegimeService $tax,
        private readonly SourceService $sources,
    ) {}

    /**
     * @param  array{qs_material_id?: string|null, price_basis?: string|null, scenario_pct?: string|null, reverse?: array<string, string|null>, target?: array{per: string, value: string}}  $input
     * @return array<string, mixed>
     */
    public function solve(Formula $formula, ProductTier $tier, array $input): array
    {
        return $this->solveFor($formula->product_type, $tier, $formula, $input);
    }

    /**
     * The same solve for a product type that may have no product yet (the assistant, P-07): without a product there is no tax, so a reverse
     * price walk reports the VAT as missing instead of assuming one.
     *
     * @param  array{qs_material_id?: string|null, price_basis?: string|null, scenario_pct?: string|null, reverse?: array<string, string|null>, target?: array{per: string, value: string}}  $input
     * @return array<string, mixed>
     */
    public function solveFor(string $productType, ProductTier $tier, ?Formula $formula, array $input): array
    {
        $run = $this->runFor($productType, $tier, $formula, $input);
        $answer = $run['answer'];

        $scenarioPct = $input['scenario_pct'] ?? null;
        if (($answer['status'] ?? null) === 'optimal' && $scenarioPct !== null && $scenarioPct !== '') {
            $scenarios = array_map(fn (array $line): array => ['materialId' => $line['materialId'], 'changePct' => DecimalNormalizer::normalize($scenarioPct)], $answer['formula']);
            $answer = $this->engine->run('tier-solve', [...$run['request'], 'scenarios' => $scenarios]);
        }

        return [...$this->present($answer, $run['names'], $run['record']?->source), 'price_basis' => $run['basis']->value];
    }

    /**
     * One optimizer run on the saved profile and the offered materials: what was sent, what came back and the profile record it read.
     * Shared by the screen's solve and by saving the answer as a draft version (J-09), so both start from exactly the same inputs.
     *
     * @param  array{qs_material_id?: string|null, price_basis?: string|null, reverse?: array<string, string|null>, target?: array{per: string, value: string}}  $input
     * @return array{request: array<string, mixed>, answer: array<string, mixed>, record: TierProfile|null, names: array<string, string>, basis: PriceBasis}
     */
    public function run(Formula $formula, ProductTier $tier, array $input): array
    {
        return $this->runFor($formula->product_type, $tier, $formula, $input);
    }

    /**
     * `target` is a retail price the person asked for in words (the assistant): it replaces the saved profile's target for this run only and cites
     * the shared "unverified entry" source, because it is typed, not documented. The saved profile is never changed.
     *
     * @param  array{qs_material_id?: string|null, price_basis?: string|null, reverse?: array<string, string|null>, target?: array{per: string, value: string}}  $input
     * @return array{request: array<string, mixed>, answer: array<string, mixed>, record: TierProfile|null, names: array<string, string>, basis: PriceBasis}
     */
    public function runFor(string $productType, ProductTier $tier, ?Formula $formula, array $input): array
    {
        // F-13: the materials are priced with the stored quotes unless the caller names another basis (the delivered cost, or the actual purchases).
        $basis = PriceBasis::tryFrom((string) ($input['price_basis'] ?? '')) ?? PriceBasis::from((string) config('landed.default_price_basis'));
        $offered = $this->offeredMaterials->offered($basis);
        $record = $this->profiles->find($productType, $tier);
        $profile = ['productType' => $productType, 'tier' => $tier->value, ...($record?->profile ?? $this->profiles->body([]))];
        $overrides = [];
        if (isset($input['target'])) {
            $profile['targetRetailPrice'] = ['per' => $input['target']['per'], 'value' => DecimalNormalizer::normalize($input['target']['value'])];
            $overrides['targetRetailPrice'] = $this->sources->unverifiedEntry()->getKey();
        }
        $hasTarget = ($profile['targetRetailPrice']['value'] ?? null) !== null;

        $request = array_filter([
            'profile' => $profile,
            'profileSourceId' => $record?->source_id,
            'sourceOverrides' => $overrides === [] ? null : $overrides,
            'materials' => $offered['materials'],
            'fxRates' => $offered['fxRates'],
            'qsMaterialId' => $input['qs_material_id'] ?? null,
            'reversePricing' => $hasTarget ? $this->reverseInput($input['reverse'] ?? []) : null,
            'tax' => $hasTarget && $formula !== null ? $this->tax->engineTax($formula) : null,
        ], fn (mixed $part): bool => $part !== null);

        return ['request' => $request, 'answer' => $this->engine->run('tier-solve', $request), 'record' => $record, 'names' => $offered['names'], 'basis' => $basis];
    }

    /**
     * The reverse-pricing inputs typed on the screen (margins, distribution, fill), as the optimizer names them. Empty fields are left out so the
     * optimizer reports each as missing.
     *
     * @param  array<string, string|null>  $reverse
     * @return array<string, string>
     */
    private function reverseInput(array $reverse): array
    {
        $map = [
            'margin_basis' => 'marginBasis',
            'factory_margin_pct' => 'factoryMarginPct',
            'distribution_cost_per_unit' => 'distributionCostPerUnit',
            'wholesaler_margin_pct' => 'wholesalerMarginPct',
            'retailer_margin_pct' => 'retailerMarginPct',
            'non_formula_cost_per_unit' => 'nonFormulaCostPerUnit',
            'pack_fill_kg' => 'packFillKg',
        ];
        $out = [];
        foreach ($map as $field => $name) {
            $value = $reverse[$field] ?? null;
            if ($value !== null && $value !== '') {
                $out[$name] = $field === 'margin_basis' ? $value : DecimalNormalizer::normalize($value);
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $answer  The optimizer's output plus `excluded` and `taxMissing`.
     * @param  array<string, string>  $names  Material names by id.
     * @return array<string, mixed>
     */
    private function present(array $answer, array $names, ?Source $source): array
    {
        $name = fn (string $id): string => $names[$id] ?? $id;
        $words = function (array $message) use ($name): string {
            $params = array_map('strval', (array) ($message['params'] ?? []));
            if (isset($params['materialId'])) {
                $params['materialId'] = $name($params['materialId']);
            }

            return $this->optimizerText((string) $message['key'], $params);
        };
        $sensitivity = array_map(fn (array $row): array => [
            ...$row,
            'material' => $name($row['materialId']),
            'formulaDelta' => array_map(fn (array $delta): array => [...$delta, 'material' => $name($delta['materialId'])], $row['formulaDelta']),
        ], $answer['sensitivity'] ?? []);

        return [
            'status' => $answer['status'],
            'ok' => $answer['ok'],
            'cost_per_kg' => $answer['costPerKg'],
            'formula' => array_map(fn (array $line): array => [...$line, 'material' => $name($line['materialId'])], $answer['formula']),
            'binding' => array_map(fn (array $row): array => [...$row, 'text' => $row['message'] === null ? $row['id'] : $words($row['message'])], $answer['binding']),
            'duals' => $answer['duals'] === null ? null : [
                'rows' => $answer['duals']['rows'],
                'reduced_costs' => array_map(fn (array $row): array => [...$row, 'material' => $name($row['materialId'])], $answer['duals']['reducedCosts']),
            ],
            'conflicts' => array_map(fn (array $conflict): array => ['id' => $conflict['id'], 'text' => $words($conflict)], $answer['conflicts']),
            'reverse' => $answer['reversePricing'] === null ? null : [
                'steps' => array_map(fn (array $step): array => ['key' => $step['key'], 'text' => $this->optimizerText($step['key'], ['value' => $step['value']]), 'value' => $step['value']], $answer['reversePricing']['steps']),
                'max_formula_cost_per_kg' => $answer['reversePricing']['maxFormulaCostPerKg'],
                'max_unit_cost' => $answer['reversePricing']['maxUnitCost'],
            ],
            'sensitivity' => $sensitivity,
            'missing' => GapText::all([...$answer['missing'], ...($answer['taxMissing'] ?? [])], $names, 'tiers.profile_fields'),
            'errors' => array_map($words, $answer['errors']),
            'warnings' => array_map(fn (string $warning): array => $this->warning($warning, $name), $answer['warnings']),
            'excluded' => array_map(fn (array $row): array => [
                'material' => $name($row['materialId']),
                'property' => $row['property'],
                'reason' => $row['reason'],
            ], $answer['excluded'] ?? []),
            'measured_requirements' => $answer['measuredRequirements'],
            'engine' => ['version' => $answer['optimizerVersion'], 'solver' => $answer['solver']['name'].' '.$answer['solver']['packageVersion'], 'input_hash' => $answer['inputHash'], 'output_hash' => $answer['outputHash']],
            'profile_source' => $source === null ? null : ['title' => $source->title, 'kind' => $source->kind],
        ];
    }

    /**
     * A warning string `key` or `key:detail` of the optimizer as `{ text }`, or `{ raw }` when it is one of the engine's own keys (the screen words those).
     *
     * @param  callable(string): string  $name
     * @return array{text: string|null, raw: string}
     */
    private function warning(string $raw, callable $name): array
    {
        if (! str_starts_with($raw, 'optimizer.')) {
            return ['text' => null, 'raw' => $raw];
        }
        [$key, $detail] = array_pad(explode(':', $raw, 2), 2, '');
        $detail = str_contains($key, 'scenario_invalid') || str_contains($key, 'function_bound') ? $name($detail) : $detail;

        return ['text' => $this->optimizerText($key, ['detail' => $detail]), 'raw' => $raw];
    }

    /** @param  array<string, string>  $params */
    private function optimizerText(string $key, array $params): string
    {
        $text = __($key, $params);

        return $text === $key ? $key : $text;
    }
}
