<?php

namespace App\Services\Quality\Usage;

use App\Enums\Confidence;
use App\Enums\Quality\DataQualityCalc;
use App\Enums\Quality\UsageValueKind;
use App\Models\Formula;
use App\Models\FormulaLine;
use App\Models\Source;
use App\Models\TradeMaterial;
use App\Services\Compliance\ComplianceEditorService;
use App\Services\Costing\CostApprovalService;
use App\Services\Material\MaterialOptionService;
use App\Support\DTOs\ValueUse;
use Illuminate\Support\Collection;

/**
 * What the compliance check of a product reads (X-01), for the products a published rule set applies to: the composition of each material on
 * the version (the weakest component's level, as the engine reads it) and, for a fragrance, the IFRA limit of the product's category. A
 * material with no composition, a fragrance with no limit for the category, or a product with no IFRA category is a gap.
 */
final class ComplianceUsageSource implements ValueUseSource
{
    public function __construct(
        private readonly CostApprovalService $approvals,
        private readonly ComplianceEditorService $ruleSets,
        private readonly MaterialOptionService $materialOptions,
    ) {}

    public function collect(Collection $formulas): array
    {
        $published = $this->ruleSets->publishedRuleSets();
        $uses = [];
        foreach ($formulas as $formula) {
            $applies = array_filter($published, fn (array $ruleSet): bool => in_array($formula->product_type, $ruleSet['productTypes'], true));
            $version = $applies === [] ? null : $this->approvals->reportingVersion($formula);
            if ($version === null) {
                continue;
            }
            $version->loadMissing('lines.tradeMaterial');
            $materials = $version->lines->mapWithKeys(fn (FormulaLine $line): array => [(string) $line->trade_material_id => $line->tradeMaterial]);
            $uses = [...$uses, ...$this->forVersion($formula, $version->version, $materials)];
        }

        return $uses;
    }

    /**
     * @param  Collection<string, TradeMaterial>  $materials
     * @return list<ValueUse>
     */
    private function forVersion(Formula $formula, int $version, Collection $materials): array
    {
        $subject = $formula->code.' · v'.$version;
        $options = $this->materialOptions->forMaterials($materials->values());
        $uses = [];
        foreach ($materials as $id => $material) {
            $option = $options[$id];
            $composition = $option['composition'];
            $url = route('materials.show', ['material' => $id, 'tab' => 'composition'], false);
            $uses[] = $composition === null
                ? ValueUse::gap(DataQualityCalc::Compliance, $formula->product_type, $formula->getKey(), $subject, UsageValueKind::Composition, $material->trade_name, 'composition', 'data_quality.composition_missing', $url)
                : ValueUse::used(DataQualityCalc::Compliance, $formula->product_type, $formula->getKey(), $subject, UsageValueKind::Composition, $material->trade_name, 'composition', $this->sourceTitle($composition['sourceId']), Confidence::from($composition['confidence']), $url);
        }

        $fragrances = $materials->filter(fn (TradeMaterial $material, string $id): bool => (bool) $options[$id]['is_fragrance']);
        if ($fragrances->isEmpty()) {
            return $uses;
        }
        if (! $formula->ifra_category) {
            return [...$uses, ValueUse::gap(DataQualityCalc::Compliance, $formula->product_type, $formula->getKey(), $subject, UsageValueKind::IfraCategory, $formula->name, 'ifra_category', 'data_quality.ifra_category_missing', route('formulas.show', $formula, false))];
        }
        foreach ($fragrances as $id => $material) {
            $limit = collect($options[$id]['ifra_limits'])->first(fn (array $row): bool => $row['category'] === $formula->ifra_category);
            $url = route('materials.show', ['material' => $id, 'tab' => 'fragrance'], false);
            $uses[] = $limit === null
                ? ValueUse::gap(DataQualityCalc::Compliance, $formula->product_type, $formula->getKey(), $subject, UsageValueKind::IfraLimit, $material->trade_name, 'ifra_limit', 'data_quality.ifra_limit_missing', $url)
                : ValueUse::used(DataQualityCalc::Compliance, $formula->product_type, $formula->getKey(), $subject, UsageValueKind::IfraLimit, $material->trade_name, 'ifra_limit', $this->sourceTitle($limit['source_id']), Confidence::from($limit['confidence']), $url);
        }

        return $uses;
    }

    private function sourceTitle(string $sourceId): ?string
    {
        return Source::query()->whereKey($sourceId)->value('title');
    }
}
