<?php

namespace App\Actions\Template;

use App\Exceptions\Domain\EngineException;
use App\Exceptions\Domain\TemplateUseRejectedException;
use App\Models\FormulaTemplate;
use App\Models\ProductFamily;
use App\Models\TradeMaterial;
use App\Services\Compliance\ReferenceRowsService;
use App\Services\Material\MaterialCompositionService;
use App\Support\Compliance\RuleSetAssembler;
use App\Support\Engine\EngineRunner;
use App\Support\Families\EngineReasonText;
use App\Support\Families\FamilyData;
use Illuminate\Database\Eloquent\Collection;

/**
 * Asks the engine to validate a filled template and run the compliance engine over it (engine checkTemplateUse), with the regulatory
 * screening of the imported CosIng and IFRA rows (N-03, N-10). PHP only gathers what the engine reads (the materials' compositions,
 * the rule sets scoped to the family, the reference rows of the CAS numbers used) and never decides a sum or a limit.
 */
final class CheckTemplateUseAction
{
    public function __construct(
        private EngineRunner $engine,
        private MaterialCompositionService $compositionService,
        private RuleSetAssembler $assembler,
        private ReferenceRowsService $referenceRows,
        private FamilyData $familyData,
    ) {}

    /**
     * @param  array<string, array{material_id?: string|null, percent_ww?: string|null}>  $fill  By template line key.
     * @return array{instance: array{lines: list<array{key: string, role: string, materialId: string, percentWW: string, qs: bool}>, sum: string, deviation: string}, compliance: list<array<string, mixed>>, overall: string}
     *
     * @throws TemplateUseRejectedException When the engine finds something missing or invalid, or a rule FAILs.
     * @throws EngineException When the engine cannot answer.
     */
    public function __invoke(FormulaTemplate $template, array $fill): array
    {
        $family = $template->family;
        $materialIds = array_values(array_filter(array_column($fill, 'material_id')));
        /** @var Collection<int, TradeMaterial> $materials */
        $materials = TradeMaterial::query()->whereIn('id', $materialIds)->get();
        $compositions = $this->compositionService->enginePayloads($materials);

        $engineFill = [];
        foreach ($fill as $key => $line) {
            $engineFill[$key] = array_filter([
                'materialId' => $line['material_id'] ?? null,
                'percentWW' => $line['percent_ww'] ?? null,
            ], fn (?string $value): bool => $value !== null && $value !== '');
        }

        $answer = $this->engine->run('check-template', [
            'template' => $this->engineTemplate($template),
            'fill' => (object) array_map(fn (array $line): object => (object) $line, $engineFill),
            'materials' => array_values(array_map(
                fn (string $id, ?array $composition): array => array_filter(['materialId' => $id, 'composition' => $composition], fn ($value): bool => $value !== null),
                array_keys($compositions),
                $compositions,
            )),
            'ruleSets' => $this->assembler->forProductType($family->code),
            // The rinse-off nature of the family is unverified research, so it is not given to the rules: a rule that needs it stays
            // UNKNOWN instead of being decided on a guess. The IFRA category is the one the E-13 map gives the family.
            'context' => array_filter(['productType' => $family->code, 'ifraCategory' => $this->namedIfraCategory($family->code)], fn (?string $value): bool => $value !== null),
            'reference' => $this->reference($family, $compositions),
        ]);

        if (($answer['ok'] ?? false) !== true) {
            throw TemplateUseRejectedException::fromEngine($answer['missing'] ?? []);
        }

        $report = $answer['report'];

        // Owner decision 18 (2026-12-07): a check that could not decide (UNKNOWN: a material with no composition, a limit that cannot be compared) blocks the use and says why.
        if (($report['overall'] ?? null) === 'UNKNOWN') {
            throw TemplateUseRejectedException::undecided($this->undecidedReasons($report));
        }

        return $report;
    }

    /**
     * What stopped the compliance check from deciding, one line per material or substance, in words.
     *
     * @param  array<string, mixed>  $report
     * @return list<string>
     */
    private function undecidedReasons(array $report): array
    {
        $gaps = array_merge(
            ...array_map(fn (array $set): array => (array) ($set['missing'] ?? []), (array) ($report['compliance'] ?? [])),
            ...[(array) ($report['reference']['missing'] ?? [])],
        );
        $names = TradeMaterial::query()->whereIn('id', array_filter(array_column($gaps, 'materialId')))->pluck('trade_name', 'id');
        $lines = [];

        foreach ($gaps as $gap) {
            $subject = isset($gap['materialId']) ? (string) ($names[$gap['materialId']] ?? $gap['materialId']) : (string) $gap['property'];
            $lines[$subject.'|'.$gap['reason']] = $subject.': '.EngineReasonText::of((string) $gap['reason']);
        }

        return array_values($lines);
    }

    /**
     * The IFRA category the E-13 map gives the family: named by the guidance, or inferred (self-reviewed, the stricter of the candidates the guidance offers),
     * so an IFRA limit is compared under the stricter reading instead of leaving every limited substance undecided.
     */
    private function namedIfraCategory(string $familyCode): ?string
    {
        return $this->familyData->ifraMappingFor($familyCode)['ifraCategory'] ?? null;
    }

    /**
     * The imported reference rows of the CAS numbers in the chosen materials, with the decisions that make them comparable.
     *
     * @param  array<string, array{components: list<array<string, string>>}|null>  $compositions
     * @return array<string, mixed>
     */
    private function reference(ProductFamily $family, array $compositions): array
    {
        $cas = collect($compositions)->filter()->flatMap(fn (array $composition): array => array_column($composition['components'], 'cas'))->filter()->unique()->values()->all();
        $answer = $this->referenceRows->forCas($cas);

        return [
            'rows' => $answer['rows'],
            'ifraCategories' => $answer['ifraCategories'],
            'options' => [
                'cosingApplies' => in_array($family->group, $answer['cosingFamilyGroups'], true),
                'cosingPercentBasis' => $answer['options']['cosingPercentBasis'],
                'ifraPercentBasis' => $answer['options']['ifraPercentBasis'],
            ],
            ...array_filter(['ifraCategory' => $this->namedIfraCategory($family->code)], fn (?string $value): bool => $value !== null),
        ];
    }

    /** @return array<string, mixed> The template as the engine's FormulaTemplate reads it. */
    private function engineTemplate(FormulaTemplate $template): array
    {
        return [
            'code' => $template->code,
            'familyCode' => $template->family->code,
            'name' => ['ar' => $template->name_ar, 'en' => $template->name_en],
            'verification' => $template->verification_status->value,
            'sourceId' => (string) $template->source_id,
            'confidence' => $template->confidence->value,
            'lines' => $template->lines,
        ];
    }
}
