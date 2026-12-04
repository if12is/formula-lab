<?php

namespace App\Services\Formula;

use App\Models\Formula;
use App\Models\IfraCategory;
use App\Support\Families\FamilyData;

/**
 * What the formula editor offers while its IFRA category is chosen (L-09): the categories of the imported IFRA guidance, and the
 * category the guidance gives the formula's product family. It is a hint with its basis (named, inferred or unmapped) and never
 * sets the category: the person decides, and a family the guidance does not settle gets no suggestion.
 */
final class IfraCategoryHintService
{
    public function __construct(private FamilyData $familyData) {}

    /**
     * @return array{categories: list<array{code: string, description: string}>, suggestion: array<string, mixed>|null}
     */
    public function forFormula(Formula $formula): array
    {
        return [
            'categories' => IfraCategory::query()
                ->whereNull('removed_at')
                ->orderBy('position')
                ->get(['code', 'description'])
                ->map(fn (IfraCategory $category): array => ['code' => (string) $category->code, 'description' => (string) $category->description])
                ->all(),
            'suggestion' => $this->suggestion($formula),
        ];
    }

    /** @return array<string, mixed>|null */
    private function suggestion(Formula $formula): ?array
    {
        $familyCode = $formula->productFamily?->code;
        $mapping = $familyCode === null ? null : $this->familyData->ifraMappingFor($familyCode);

        if ($mapping === null) {
            return null;
        }

        return [
            'category' => $mapping['ifraCategory'],
            'basis' => $mapping['basis'],
            'candidates' => $mapping['otherCandidates'],
            'registry_category' => $mapping['familyFileCategory'],
            'agrees_with_registry' => $mapping['agreesWithFamilyFile'],
            'confidence' => $this->familyData->ifraMapSource()['confidence'] ?? null,
        ];
    }
}
