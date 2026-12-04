<?php

namespace App\Services\Assistant\Tools;

use App\Enums\Assistant\AssistantDataCategory;
use App\Enums\DataQa\DataQaSeverity;
use App\Models\DataQaDecision;
use App\Models\TradeMaterial;
use App\Services\DataQa\DataQaDetectionService;
use App\Support\Assistant\AssistantTool;
use App\Support\Assistant\Concerns\BuildsToolAnswers;
use App\Support\Assistant\ToolContext;
use App\Support\DataQa\FindingText;
use Illuminate\Validation\Rule;

/**
 * The data cleaning assistant's findings (P-06), read-only: the engine's checks over the stored, sourced material data (a SAP outside its stored
 * range, a percentage outside 0..100, a composition that does not add up, a purchase unit with no conversion). The detection is the engine's; the
 * model only words and orders what comes back (the engine's order: most serious first). It has no way to change data: every finding names the
 * proposed change in words, and the decision (accept or reject, with a reason) is a person's, on the review screen. A range that is not stored is
 * "range unknown" information, never a violation.
 */
final class DataQualityFindingsTool implements AssistantTool
{
    use BuildsToolAnswers;

    public function __construct(
        private readonly DataQaDetectionService $detection,
        private readonly FindingText $text,
    ) {}

    public function name(): string
    {
        return 'data_quality_findings';
    }

    public function description(): string
    {
        return 'List the data-quality conflicts the engine found in the stored, sourced material data (optionally for one materialId, or one severity: error, warning, info): a SAP outside its stored range, a percentage outside 0 to 100, a composition that does not add up, a purchase unit with no conversion factor. Each finding has an explanation, the figures compared with their sources and confidence, and the PROPOSED change in words. Present them most serious first as proposals only: nothing is changed by this tool and the decision (accept or reject, with a reason) is the person\'s, on the review screen at reviewPath. A range that is not stored is "range unknown" information, not a violation.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'materialId' => ['type' => 'string', 'description' => 'Limit the findings to one trade material.'],
                'severity' => ['type' => 'string', 'enum' => DataQaSeverity::values(), 'description' => 'Only findings of this severity.'],
            ],
            'additionalProperties' => false,
        ];
    }

    public function dataCategories(array $input): array
    {
        // The findings quote stored percentages (composition, active matter) and reference prices.
        return [AssistantDataCategory::FormulaComposition, AssistantDataCategory::FormulaCost];
    }

    public function __invoke(array $input, ToolContext $context): array
    {
        $valid = $this->validated($input, ['materialId' => ['nullable', 'uuid'], 'severity' => ['nullable', Rule::enum(DataQaSeverity::class)]]);

        $only = null;
        if (isset($valid['materialId'])) {
            $only = TradeMaterial::query()->ingredients()->find($valid['materialId']);
            if ($only === null) {
                return $this->missing([['property' => 'material', 'reason' => 'material.not_found']]);
            }
        }

        $materials = $this->detection->scope($only);
        $report = $this->detection->detect($materials);
        $names = $materials->pluck('trade_name', 'id');
        $decided = DataQaDecision::query()->whereIn('fingerprint', array_column($report['findings'], 'fingerprint'))->pluck('decision', 'fingerprint');

        $open = array_values(array_filter(
            $report['findings'],
            fn (array $finding): bool => ! isset($decided[$finding['fingerprint']]) && (! isset($valid['severity']) || $finding['severity'] === $valid['severity']),
        ));
        $limit = (int) config('assistant.data_qa_limit');
        $shown = array_slice($open, 0, $limit);

        return $this->answer([
            'count' => count($open),
            'shown' => count($shown),
            'alreadyDecided' => count($decided),
            'findings' => array_map(fn (array $finding): array => [
                'material' => $names[$finding['materialId']] ?? $finding['materialId'],
                'materialId' => $finding['materialId'],
                'check' => $finding['check'],
                'severity' => $finding['severity'],
                'property' => $finding['property'],
                'explanation' => $this->text->explanation($finding['check'], $finding['property'], $finding['facts']),
                'facts' => $finding['facts'],
                'proposedChange' => $this->text->fix($finding['fix']),
                'changesData' => $finding['fix'] !== null,
                'refs' => array_values(array_filter($finding['refs'], fn (array $ref): bool => isset($ref['confidence']))),
            ], $shown),
            'decisionBelongsToPerson' => true,
            'reviewPath' => __('data_qa.tool.review_path', [], 'ar'),
        ], array_map(fn (array $skip): string => $skip['reason'], $report['skipped']));
    }
}
