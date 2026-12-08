<?php

namespace App\Services\Tax;

use App\Enums\SourceKind;
use App\Enums\TaxMode;
use App\Exceptions\Domain\InvalidTaxSettingException;
use App\Models\Formula;
use App\Models\TaxRegime;
use App\Support\DecimalNormalizer;
use Illuminate\Support\Collection;

/**
 * Reads the tax of products: the options a product may choose, the dated regimes the engine checks the chosen rate
 * against, and the rate Sanad gets. No rate is written here: the allowed rates are config/tax.php and each one is
 * backed by a regime row (source, confidence, validity). Nothing is ever defaulted to a rate.
 */
final class TaxRegimeService
{
    /** Prefix of the select value of a rate: "rate:14". */
    public const RATE_PREFIX = 'rate:';

    public function asOf(): string
    {
        return now()->toDateString();
    }

    /** @return list<string> Allowed rates as plain decimal strings. */
    public function allowedRates(): array
    {
        return array_map(fn (string $rate): string => DecimalNormalizer::normalize($rate), config('tax.allowed_rates'));
    }

    /** @return list<array{value: string, label: string}> */
    public function settingOptions(): array
    {
        return [
            ['value' => TaxMode::Disabled->value, 'label' => __('tax.options.disabled')],
            ...array_map(fn (string $rate): array => ['value' => self::RATE_PREFIX.$rate, 'label' => __('tax.options.rate', ['rate' => $rate])], $this->allowedRates()),
        ];
    }

    /** @return list<string> */
    public function settingValues(): array
    {
        return array_column($this->settingOptions(), 'value');
    }

    /** The select value of a formula's tax: "disabled", "rate:<rate>", or null while none was chosen. */
    public function settingOf(Formula $formula): ?string
    {
        return match ($formula->tax_mode) {
            TaxMode::Disabled => TaxMode::Disabled->value,
            TaxMode::Rate => self::RATE_PREFIX.DecimalNormalizer::normalize((string) $formula->tax_rate_pct),
            null => null,
        };
    }

    /** The decimal rate of a formula in plain text, or null when tax is disabled or not chosen. */
    public function rateOf(Formula $formula): ?string
    {
        return $formula->tax_mode === TaxMode::Rate ? DecimalNormalizer::normalize((string) $formula->tax_rate_pct) : null;
    }

    /**
     * The regimes of the configured tax, as the engine's TaxRegime. A formula is its own product family: the regime is a
     * rate of this tax, valid for the dates it says, and the engine picks the one of the chosen rate in force on the price date.
     *
     * @param  ?string  $registryFamilyId  The registry family (K-01) of the product: its own regimes override the general ones of the same rate.
     * @return list<array<string, string>>
     */
    public function engineRegimes(string $productFamilyId, ?string $registryFamilyId = null): array
    {
        return $this->regimes($registryFamilyId)->map(fn (TaxRegime $regime): array => [
            'productFamilyId' => $productFamilyId,
            'taxType' => $regime->tax_type,
            'ratePct' => DecimalNormalizer::normalize((string) $regime->rate_pct),
            'validFrom' => $regime->valid_from->toDateString(),
            ...($regime->valid_to === null ? [] : ['validTo' => $regime->valid_to->toDateString()]),
            'sourceId' => $regime->source_id,
            'confidence' => $regime->confidence,
        ])->all();
    }

    /**
     * The tax of a product as the engine's price waterfall reads it (`resolveProductTax` input): the setting (absent while none was chosen,
     * never a default), the dated regimes of this tax, the tax type and the calculation date (`$asOf`, an ISO date; today when none is given). The engine checks the rate against the regimes.
     *
     * @return array<string, mixed>
     */
    public function engineTax(Formula $formula, ?string $asOf = null): array
    {
        $setting = match ($formula->tax_mode) {
            TaxMode::Disabled => ['mode' => 'disabled'],
            TaxMode::Rate => ['mode' => 'rate', 'ratePct' => (string) $this->rateOf($formula)],
            null => null,
        };

        return array_filter([
            'setting' => $setting,
            'regimes' => $this->engineRegimes((string) $formula->getKey(), $formula->product_family_id),
            'productFamilyId' => (string) $formula->getKey(),
            'taxType' => config('tax.type'),
            'asOf' => $asOf ?? $this->asOf(),
        ], fn (mixed $part): bool => $part !== null);
    }

    /**
     * Props of the pricing/tax panel of the editor.
     *
     * @return array<string, mixed>
     */
    public function editorProps(Formula $formula): array
    {
        $regimes = $this->regimes($formula->product_family_id);

        return [
            'scheduleTax' => $this->scheduleTax(),
            'setting' => $this->settingOf($formula),
            'options' => $this->settingOptions(),
            'taxType' => config('tax.type'),
            'asOf' => $this->asOf(),
            'regimes' => $this->engineRegimes((string) $formula->getKey(), $formula->product_family_id),
            'regimeInfo' => $regimes->map(fn (TaxRegime $regime): array => [
                'ratePct' => DecimalNormalizer::normalize((string) $regime->rate_pct),
                'validFrom' => $regime->valid_from->toDateString(),
                'validTo' => $regime->valid_to?->toDateString(),
                'verification' => $regime->verification,
                'familyName' => $regime->productFamily?->displayName(),
                'confidence' => $regime->confidence,
                'sourceId' => $regime->source_id,
                'sourceTitle' => $regime->source->title,
                'sourceKind' => SourceKind::labelFor($regime->source->kind),
            ])->all(),
            'urls' => ['update' => route('formulas.tax.update', $formula, false)],
        ];
    }

    /**
     * The `tax_rate` of the Sanad product payload: null when the product's tax is disabled (no tax line), otherwise the
     * rate as a decimal string with the contract's places ("14.00", "0.00" for a 0 % product).
     *
     * @throws InvalidTaxSettingException When no tax was chosen, or a chosen rate has no regime in force today.
     */
    public function sanadTaxRate(Formula $formula): ?string
    {
        if ($formula->tax_mode === null) {
            throw InvalidTaxSettingException::settingMissing($formula->code);
        }

        $rate = $this->rateOf($formula);

        if ($rate === null) {
            return null;
        }

        $asOf = $this->asOf();
        $inForce = $this->regimes($formula->product_family_id)->contains(fn (TaxRegime $regime): bool => DecimalNormalizer::normalize((string) $regime->rate_pct) === $rate
            && $regime->valid_from->toDateString() <= $asOf
            && ($regime->valid_to === null || $regime->valid_to->toDateString() >= $asOf));

        if (! $inForce) {
            throw InvalidTaxSettingException::regimeMissing($rate, $asOf);
        }

        return $this->withPlaces($rate, (int) config('tax.sanad_rate_places'));
    }

    /**
     * The schedule ("table") tax of the app: no rate is held, so it is never added to a price and the screens say it is undecided.
     *
     * @return array{ratePct: ?string, decided: bool}
     */
    public function scheduleTax(): array
    {
        $rate = config('tax.schedule_tax.rate_pct');

        return ['ratePct' => $rate === null ? null : DecimalNormalizer::normalize((string) $rate), 'decided' => $rate !== null];
    }

    /**
     * The regimes of the configured tax that apply to a product of this registry family: the general ones, except for a rate the
     * family has regimes of its own for (those replace the general rows of that rate, so the engine never sees two rows of one rate).
     *
     * @return Collection<int, TaxRegime>
     */
    public function regimes(?string $registryFamilyId = null): Collection
    {
        $rows = TaxRegime::query()->with(['source', 'productFamily'])
            ->where('tax_type', config('tax.type'))
            ->where(fn ($query) => $query->whereNull('product_family_id')->when($registryFamilyId !== null, fn ($inner) => $inner->orWhere('product_family_id', $registryFamilyId)))
            ->orderBy('rate_pct')->orderBy('valid_from')->get();

        $ownRates = $rows->whereNotNull('product_family_id')->map(fn (TaxRegime $regime): string => DecimalNormalizer::normalize((string) $regime->rate_pct))->unique()->all();

        return $rows->reject(fn (TaxRegime $regime): bool => $regime->product_family_id === null && in_array(DecimalNormalizer::normalize((string) $regime->rate_pct), $ownRates, true))->values();
    }

    /** "14" -> "14.00": text padding only, no arithmetic. */
    private function withPlaces(string $rate, int $places): string
    {
        [$int, $frac] = array_pad(explode('.', $rate, 2), 2, '');

        return $places === 0 ? $int : $int.'.'.str_pad(substr($frac, 0, $places), $places, '0');
    }
}
