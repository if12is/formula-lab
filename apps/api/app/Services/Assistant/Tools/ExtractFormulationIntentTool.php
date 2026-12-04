<?php

namespace App\Services\Assistant\Tools;

use App\Enums\ProductTier;
use App\Models\Formula;
use App\Services\Tiers\TierProfileService;
use App\Support\Assistant\AssistantTool;
use App\Support\Assistant\Concerns\BuildsToolAnswers;
use App\Support\Assistant\FormulationLexicon;
use App\Support\Assistant\ToolContext;
use App\Support\Families\FamilyData;
use Illuminate\Validation\Rule;

/**
 * P-07, step one of "I want an economy shampoo at 35 pounds": the model puts what the person asked for into this strict structure and this tool
 * decides what is really stated. Nothing here is computed, and nothing is guessed: a product family, tier, price basis, margin basis or product
 * code counts only when the model quotes words the person typed AND those words mean the value (FormulationLexicon); a number must be one the
 * person wrote (the turn already checks every number a tool is given). Whatever is not stated comes back in `missing`, which the assistant asks the
 * person for. The tier profile is then looked up (never created): no saved profile for the family and tier is `missing: tier_profile`.
 * The validated request is what optimize_tier reads, so a tier or price the model made up cannot reach the optimizer.
 */
final class ExtractFormulationIntentTool implements AssistantTool
{
    use BuildsToolAnswers;

    private const PER = ['unit', 'kg'];

    private const BASES = ['markup_on_cost', 'margin_on_price'];

    /** Input key => the key the optimizer's reverse pricing reads. */
    private const COMMERCIAL = [
        'factoryMarginPct' => 'factory_margin_pct',
        'distributionCostPerUnit' => 'distribution_cost_per_unit',
        'wholesalerMarginPct' => 'wholesaler_margin_pct',
        'retailerMarginPct' => 'retailer_margin_pct',
        'nonFormulaCostPerUnit' => 'non_formula_cost_per_unit',
    ];

    public function __construct(
        private readonly FamilyData $families,
        private readonly FormulationLexicon $lexicon,
        private readonly TierProfileService $profiles,
    ) {}

    public function name(): string
    {
        return 'extract_formulation_intent';
    }

    public function description(): string
    {
        return 'FIRST step for any request to make a formula (for example "an economy shampoo at 35 pounds"). Put in only what the person actually wrote; leave a field out when they did not say it, never guess it. For productFamily, tier, targetPricePer, marginBasis and formulaCode also give, in quotes, the exact words of the person you took it from (quotes.productFamily, quotes.tier, quotes.targetPrice for the price and its basis, quotes.marginBasis, quotes.formulaCode): a value whose quote is not the person\'s own words, or does not mean it, is refused. Numbers (price, fill in kg, margins, costs) must be the ones the person wrote. The answer lists in missing everything still to ask the person (family, tier, the price and what it is per, the fill in kg when the price is per unit, whether a saved tier profile exists); ask for exactly those, do not fill them. When missing is empty call optimize_tier with the same productType and tier.';
    }

    public function inputSchema(): array
    {
        $decimal = fn (string $about): array => ['type' => 'string', 'description' => $about.' A decimal string, exactly as the person wrote it.'];

        return [
            'type' => 'object',
            'properties' => [
                'productFamily' => ['type' => 'string', 'enum' => $this->familyCodes(), 'description' => 'The product family code the person asked for.'],
                'tier' => ['type' => 'string', 'enum' => ProductTier::values(), 'description' => 'economy, mid or premium: only if the person named it.'],
                'targetPriceEGP' => $decimal('The price the person wants, in EGP.'),
                'targetPricePer' => ['type' => 'string', 'enum' => self::PER, 'description' => 'What the price is for: one unit (a pack, bottle, piece) or one kg. Only if the person said.'],
                'packFillKg' => $decimal('The fill of one unit in kg, when the price is per unit.'),
                'marginBasis' => ['type' => 'string', 'enum' => self::BASES, 'description' => 'Whether the margins are a markup on cost or a margin on price. Only if the person said.'],
                'factoryMarginPct' => $decimal('Factory margin %.'),
                'distributionCostPerUnit' => $decimal('Distribution cost per unit, EGP.'),
                'wholesalerMarginPct' => $decimal('Wholesaler margin %.'),
                'retailerMarginPct' => $decimal('Retailer margin %.'),
                'nonFormulaCostPerUnit' => $decimal('Packaging and other cost per unit that is not the formula, EGP.'),
                'formulaCode' => ['type' => 'string', 'description' => 'The code of an existing product (formula) the person named: its tax is used and the result can be saved as a draft of it.'],
                'quotes' => [
                    'type' => 'object',
                    'description' => 'The person\'s own words each stated value was taken from.',
                    'properties' => [
                        'productFamily' => ['type' => 'string'],
                        'tier' => ['type' => 'string'],
                        'targetPrice' => ['type' => 'string', 'description' => 'The words with the price and what it is per.'],
                        'marginBasis' => ['type' => 'string'],
                        'formulaCode' => ['type' => 'string'],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            'additionalProperties' => false,
        ];
    }

    public function dataCategories(array $input): array
    {
        return [];
    }

    public function __invoke(array $input, ToolContext $context): array
    {
        $decimal = ['nullable', 'string', 'regex:/^\d+(\.\d+)?$/'];
        $valid = $this->validated($input, [
            'productFamily' => ['nullable', Rule::in($this->familyCodes())],
            'tier' => ['nullable', Rule::enum(ProductTier::class)],
            'targetPriceEGP' => $decimal,
            'targetPricePer' => ['nullable', Rule::in(self::PER)],
            'packFillKg' => $decimal,
            'marginBasis' => ['nullable', Rule::in(self::BASES)],
            ...array_fill_keys(array_keys(self::COMMERCIAL), $decimal),
            'formulaCode' => ['nullable', 'string', 'max:100'],
            'quotes' => ['nullable', 'array'],
            'quotes.productFamily' => ['nullable', 'string', 'max:300'],
            'quotes.tier' => ['nullable', 'string', 'max:300'],
            'quotes.targetPrice' => ['nullable', 'string', 'max:300'],
            'quotes.marginBasis' => ['nullable', 'string', 'max:300'],
            'quotes.formulaCode' => ['nullable', 'string', 'max:300'],
        ]);
        $quotes = (array) ($valid['quotes'] ?? []);
        $texts = $context->userTexts;
        $missing = [];

        // A value is stated only when its quote is the person's own words and holds a word that means it.
        $stated = function (?string $value, string $quoteKey, callable $means) use ($quotes, $texts): ?bool {
            if ($value === null) {
                return null;
            }
            $quote = (string) ($quotes[$quoteKey] ?? '');

            return $quote !== '' && $this->lexicon->typed($quote, $texts) && $means($quote, $value);
        };

        $family = $this->accept($missing, 'productFamily', $valid['productFamily'] ?? null, $stated($valid['productFamily'] ?? null, 'productFamily', fn (string $q, string $v): bool => $this->lexicon->mentionsFamily($q, $v)));
        $tier = $this->accept($missing, 'tier', $valid['tier'] ?? null, $stated($valid['tier'] ?? null, 'tier', fn (string $q, string $v): bool => $this->lexicon->mentionsTier($q, $v)));
        $per = $this->accept($missing, 'targetPricePer', $valid['targetPricePer'] ?? null, $stated($valid['targetPricePer'] ?? null, 'targetPrice', fn (string $q, string $v): bool => $this->lexicon->mentionsPer($q, $v)));
        $price = $this->accept($missing, 'targetPriceEGP', $valid['targetPriceEGP'] ?? null, $stated($valid['targetPriceEGP'] ?? null, 'targetPrice', fn (string $q, string $v): bool => $this->lexicon->mentions($q, $v)));
        $basis = $this->accept($missing, 'marginBasis', $valid['marginBasis'] ?? null, $stated($valid['marginBasis'] ?? null, 'marginBasis', fn (string $q, string $v): bool => $this->lexicon->mentionsBasis($q, $v)), required: false);
        $code = $this->accept($missing, 'formulaCode', $valid['formulaCode'] ?? null, $stated($valid['formulaCode'] ?? null, 'formulaCode', fn (string $q, string $v): bool => $this->lexicon->mentions($q, $v)), required: false);

        if ($per === 'unit' && ($valid['packFillKg'] ?? null) === null) {
            $missing[] = ['property' => 'packFillKg', 'reason' => 'intent.missing'];
        }

        $formula = null;
        if ($code !== null) {
            $formula = Formula::query()->whereRaw('lower(code) = ?', [mb_strtolower($code)])->first();
            if ($formula === null) {
                $missing[] = ['property' => 'formulaCode', 'reason' => 'formula.not_found'];
            } elseif ($family !== null && $formula->product_type !== $family) {
                $missing[] = ['property' => 'productFamily', 'reason' => 'intent.family_differs_from_product'];
            }
        }

        $profile = null;
        if ($family !== null && $tier !== null) {
            $record = $this->profiles->find($family, ProductTier::from($tier));
            $profile = ['defined' => $record !== null, 'source' => $record?->source?->title];
            if ($record === null) {
                $missing[] = ['property' => 'tier_profile', 'reason' => 'optimizer.profile_not_defined'];
            }
        }

        $reverse = array_filter([
            'margin_basis' => $basis,
            ...array_combine(array_values(self::COMMERCIAL), array_map(fn (string $key): ?string => $valid[$key] ?? null, array_keys(self::COMMERCIAL))),
            'pack_fill_kg' => $per === 'unit' ? ($valid['packFillKg'] ?? null) : null,
        ], fn (?string $value): bool => $value !== null);

        $data = [
            'intent' => array_filter([
                'productFamily' => $family,
                'tier' => $tier,
                'target' => $price === null || $per === null ? null : ['priceEGP' => $price, 'per' => $per, 'packFillKg' => $per === 'unit' ? ($valid['packFillKg'] ?? null) : null],
                'reverse' => $reverse === [] ? null : $reverse,
                'formulaId' => $formula?->getKey(),
                'formulaCode' => $formula?->code,
            ], fn (mixed $part): bool => $part !== null),
            'profile' => $profile,
            'tiers' => ProductTier::values(),
        ];

        return $missing === [] ? $this->answer($data) : $this->missing($missing, $data);
    }

    /**
     * The value when it is stated, else null with what to ask for in `$missing` (a value that was given but not evidenced is `intent.not_stated`).
     *
     * @param  list<array<string, mixed>>  $missing
     */
    private function accept(array &$missing, string $property, ?string $value, ?bool $stated, bool $required = true): ?string
    {
        if ($value === null) {
            if ($required) {
                $missing[] = ['property' => $property, 'reason' => 'intent.missing'];
            }

            return null;
        }
        if ($stated !== true) {
            $missing[] = ['property' => $property, 'reason' => 'intent.not_stated'];

            return null;
        }

        return $value;
    }

    /** @return list<string> */
    private function familyCodes(): array
    {
        return array_column($this->families->registry()['families'], 'code');
    }
}
