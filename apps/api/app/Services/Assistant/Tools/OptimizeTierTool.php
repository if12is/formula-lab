<?php

namespace App\Services\Assistant\Tools;

use App\Enums\Assistant\AssistantDataCategory;
use App\Enums\ProductTier;
use App\Models\Formula;
use App\Models\Price;
use App\Models\TradeMaterial;
use App\Services\Material\MaterialDetailService;
use App\Services\Tiers\TierSolveService;
use App\Support\Assistant\AssistantTool;
use App\Support\Assistant\Concerns\BuildsToolAnswers;
use App\Support\Assistant\ToolContext;
use App\Support\Engine\EngineRunner;
use Illuminate\Validation\Rule;

/**
 * The tier optimizer (least-cost LP, HiGHS) for a product type and tier. The tier profile comes from config/assistant.php, which is
 * empty until the chemist decides the profiles (J-02): without one the tool answers `missing: tier_profile`. The materials are the
 * ones the person names, with their dated EGP-per-kg price and sourced active matter; a value that is not sourced is a gap, not a default.
 * Whatever it returns is a DRAFT formula that only the lab can promote.
 *
 * Without `availableMaterialIds` it is the assistant's formulation request (P-07): it runs the optimizer exactly as the tiers screen does (the saved
 * tier profile, the offered materials with their dated quotes, the product's tax) for what the person asked, which it reads from the request
 * extract_formulation_intent validated in the same turn (never from this call's own fields), so a tier or price the model made up cannot reach the
 * optimizer. The target price goes through the engine's reverse price ladder to the most the formula may cost per kg. When the request names a
 * product the answer carries a `draftProposal`: a person confirms it on the panel, and the existing draft-save action does the saving.
 */
final class OptimizeTierTool implements AssistantTool
{
    use BuildsToolAnswers;

    private const PER = ['L', 'kg', 'pack'];

    public function __construct(
        private readonly EngineRunner $engine,
        private readonly MaterialDetailService $materials,
        private readonly TierSolveService $solver,
    ) {}

    public function name(): string
    {
        return 'optimize_tier';
    }

    public function description(): string
    {
        return 'Least-cost LP (HiGHS) for a product type and tier (economy, mid, premium) from the stored tier profile. Deterministic. Returns a DRAFT formula with cost per kg and the binding constraints, or why it is infeasible, or what is missing (profile, prices, active matter, margins, tax). With availableMaterialIds it uses exactly those materials. For a request to make a formula do NOT pass availableMaterialIds: call extract_formulation_intent first, then call this with the same productType and tier, and it optimizes the request the person stated (target price walked back to the most the formula may cost per kg by the engine). The formula stays draft until it is tested in the lab; a person decides whether to save it.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'productType' => ['type' => 'string', 'description' => 'A product family code.'],
                'tier' => ['type' => 'string', 'enum' => ProductTier::values()],
                'targetRetailPriceEGP' => ['type' => 'string', 'description' => 'The retail price the user wants, a decimal string, per `per`.'],
                'per' => ['type' => 'string', 'enum' => self::PER],
                'availableMaterialIds' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Ids of the trade materials the optimizer may use. Leave out for the person\'s validated request.'],
                'qsMaterialId' => ['type' => 'string', 'description' => 'The material that balances the formula to 100 %, when the person named one.'],
            ],
            'required' => ['productType', 'tier'],
            'additionalProperties' => false,
        ];
    }

    public function dataCategories(array $input): array
    {
        return [AssistantDataCategory::FormulaComposition, AssistantDataCategory::FormulaCost];
    }

    public function __invoke(array $input, ToolContext $context): array
    {
        $valid = $this->validated($input, [
            'productType' => ['required', 'string', 'max:100'],
            'tier' => ['required', Rule::enum(ProductTier::class)],
            'targetRetailPriceEGP' => ['nullable', 'string', 'regex:/^\d+(\.\d+)?$/'],
            'per' => ['nullable', Rule::in(self::PER)],
            'availableMaterialIds' => ['nullable', 'array', 'max:100'],
            'availableMaterialIds.*' => ['uuid'],
            'qsMaterialId' => ['nullable', 'uuid'],
        ]);

        if (($valid['availableMaterialIds'] ?? []) === [] && $this->isFormulationRequest($context)) {
            return $this->formulationRequest($valid, $context);
        }

        $profile = config("assistant.tier_profiles.{$valid['productType']}.{$valid['tier']}");
        if (! is_array($profile)) {
            return $this->missing([['property' => 'tier_profile', 'reason' => 'optimizer.profile_not_defined']]);
        }

        $ids = array_values(array_unique($valid['availableMaterialIds'] ?? []));
        if ($ids === []) {
            return $this->missing([['property' => 'availableMaterialIds', 'reason' => 'input.missing']]);
        }

        if (isset($valid['targetRetailPriceEGP'])) {
            // The price the user asked for is the target; its source is the request itself.
            $profile['targetRetailPrice'] = ['per' => $valid['per'] ?? ($profile['targetRetailPrice']['per'] ?? 'pack'), 'value' => $valid['targetRetailPriceEGP']];
            $profile['sources']['targetRetailPrice'] = 'user_request';
        }

        $materials = TradeMaterial::query()->whereIn('id', $ids)->get();
        $unknown = array_values(array_diff($ids, $materials->pluck('id')->all()));
        if ($unknown !== []) {
            return $this->missing(array_map(fn (string $id): array => ['materialId' => $id, 'property' => 'material', 'reason' => 'material.not_found'], $unknown));
        }

        $answer = $this->engine->run('optimize-tier', [
            'profile' => $profile,
            'materials' => $materials->map(fn (TradeMaterial $material): array => $this->optimizerMaterial($material))->values()->all(),
        ]);

        $data = array_intersect_key($answer, array_flip(['status', 'formula', 'costPerKg', 'binding', 'conflicts', 'errors', 'reversePricing', 'measuredRequirements', 'sensitivity']));
        $data['draft'] = true;
        $missing = (array) ($answer['missing'] ?? []);

        return ($answer['ok'] ?? false) === true
            ? $this->answer($data, (array) ($answer['warnings'] ?? []))
            : $this->missing($missing, $data, (array) ($answer['warnings'] ?? []));
    }

    /**
     * The optimizer's view of a material: the newest EGP-per-kg quote and the newest sourced active matter. A missing part is left out,
     * so the optimizer reports it as missing.
     *
     * @return array<string, mixed>
     */
    private function optimizerMaterial(TradeMaterial $material): array
    {
        $row = ['materialId' => $material->getKey()];

        $price = Price::query()
            ->where('trade_material_id', $material->getKey())
            ->where('currency', 'EGP')
            ->where('per_unit', 'kg')
            ->orderByDesc('quoted_on')
            ->orderBy('confidence')
            ->first();
        if ($price !== null) {
            $row['price'] = ['value' => $price->amount, 'unit' => 'EGP', 'sourceId' => $price->source_id, 'confidence' => $price->confidence->value, 'validFrom' => $price->quoted_on->toDateString()];
        }

        foreach ($this->materials->properties($material) as $value) {
            if ($value['property'] === 'active_matter' && $value['value'] !== null && $value['unit'] === '%w/w') {
                $row['activeMatterPct'] = ['value' => $value['value'], 'unit' => '%w/w', 'sourceId' => $value['source_id'], 'confidence' => $value['confidence'], 'validFrom' => $value['valid_from']];
                break;
            }
        }

        return $row;
    }

    /** A turn with the person's words (a real conversation) or a validated request is a formulation request when no materials are listed; a bare programmatic call is not. */
    private function isFormulationRequest(ToolContext $context): bool
    {
        return $context->userTexts !== [] || $context->latest('extract_formulation_intent') !== null;
    }

    /**
     * @param  array<string, mixed>  $valid
     * @return array{ok: bool, data: array<string, mixed>, missing: list<array<string, mixed>>, warnings: list<string>}
     */
    private function formulationRequest(array $valid, ToolContext $context): array
    {
        $stated = $context->latest('extract_formulation_intent');
        if ($stated === null || ($stated['ok'] ?? false) !== true) {
            return $this->missing([['property' => 'intent', 'reason' => 'intent.not_confirmed']]);
        }
        $intent = (array) $stated['data']['intent'];
        if (($intent['productFamily'] ?? null) !== $valid['productType'] || ($intent['tier'] ?? null) !== $valid['tier']) {
            return $this->missing([['property' => 'intent', 'reason' => 'intent.differs_from_request']]);
        }

        $formula = isset($intent['formulaId']) ? Formula::query()->find($intent['formulaId']) : null;
        $target = (array) $intent['target'];
        $tier = ProductTier::from($valid['tier']);
        $input = [
            'qs_material_id' => $valid['qsMaterialId'] ?? null,
            'target' => ['per' => $target['per'] === 'unit' ? 'pack' : 'kg', 'value' => (string) $target['priceEGP']],
            'reverse' => (array) ($intent['reverse'] ?? []),
        ];
        $answer = $this->solver->solveFor($valid['productType'], $tier, $formula, $input);

        $optimal = ($answer['status'] ?? null) === 'optimal';
        $data = [
            'status' => $answer['status'],
            'draft' => true,
            'tier' => $valid['tier'],
            'productType' => $valid['productType'],
            'request' => ['targetPriceEGP' => $target['priceEGP'], 'per' => $target['per'], 'packFillKg' => $target['packFillKg'] ?? null],
            'costPerKg' => $answer['cost_per_kg'],
            'formula' => array_map(fn (array $line): array => [
                'material' => $line['material'],
                'materialId' => $line['materialId'],
                'percentWW' => $line['percentWW'],
                'priceEGPperKg' => $line['priceEGPperKg'],
                'costEGPperKg' => $line['costEGPperKg'],
                'sourceId' => $line['priceSourceId'],
                'confidence' => $line['priceConfidence'],
            ], $answer['formula']),
            'binding' => array_map(fn (array $row): array => ['id' => $row['id'], 'text' => $row['text']], $answer['binding']),
            'conflicts' => $answer['conflicts'],
            'reversePricing' => $answer['reverse'] === null ? null : [
                'steps' => array_map(fn (array $step): array => ['text' => $step['text'], 'value' => $step['value']], $answer['reverse']['steps']),
                'maxUnitCost' => $answer['reverse']['max_unit_cost'],
                'maxFormulaCostPerKg' => $answer['reverse']['max_formula_cost_per_kg'],
            ],
            'excluded' => $answer['excluded'],
            'profileSource' => $answer['profile_source']['title'] ?? null,
            'errors' => $answer['errors'],
            'draftProposal' => $optimal && $formula !== null ? $this->proposal($formula, $tier, $input, $answer) : null,
        ];
        $warnings = array_values(array_filter(array_map(fn (array $warning): ?string => $warning['raw'], $answer['warnings'])));

        if ($optimal) {
            return $this->answer($data, $warnings);
        }

        return $this->missing($this->gaps($answer['missing']), $data, $warnings);
    }

    /**
     * What the panel posts back to the existing draft-save action once the person confirms: the inputs of this run, never its numbers.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $answer
     * @return array<string, mixed>
     */
    private function proposal(Formula $formula, ProductTier $tier, array $input, array $answer): array
    {
        return [
            'formulaId' => $formula->getKey(),
            'formulaCode' => $formula->code,
            'tier' => $tier->value,
            'qsMaterialId' => $input['qs_material_id'],
            'targetPer' => $input['target']['per'],
            'targetValue' => $input['target']['value'],
            'reverse' => $input['reverse'],
            'costPerKg' => $answer['cost_per_kg'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $gaps
     * @return list<array<string, mixed>>
     */
    private function gaps(array $gaps): array
    {
        return array_values(array_map(
            fn (array $gap): array => array_filter(array_intersect_key($gap, ['materialId' => 1, 'property' => 1, 'reason' => 1, 'subject' => 1, 'text' => 1]), fn (mixed $part): bool => $part !== null),
            $gaps,
        ));
    }
}
