<?php

namespace App\Services\Assistant\Tools;

use App\Models\ProductFamily;
use App\Services\StartingPoints\StartingRangeService;
use App\Support\Assistant\AssistantTool;
use App\Support\Assistant\Concerns\BuildsToolAnswers;
use App\Support\Assistant\ToolContext;
use App\Support\Families\FamilyData;

/**
 * SP-1: the sourced ranges and starting formulas of a product family, read from the starting points tables and quoted with their source,
 * where in it, the source's own words and confidence. Read-only reference data: no company data leaves, so it is never gated by consent.
 * It never computes, converts or suggests a number of its own: a role with no row comes back in `missing` as "no sourced range yet".
 */
final class GetStartingPointTool implements AssistantTool
{
    use BuildsToolAnswers;

    public function __construct(
        private readonly StartingRangeService $ranges,
        private readonly FamilyData $families,
    ) {}

    public function name(): string
    {
        return 'get_starting_point';
    }

    public function description(): string
    {
        return 'Quote the sourced starting points of a product family: the permissible range per functional role (minimum, typical, maximum, in % w/w or % v/v exactly as the source states) and any full starting formula a published source gives, each with its source, where in the source, the source\'s own words, retrieval date and confidence (L1 best to L6). These are suggestions from published sources, not limits and not approved formulas. A role the sources do not cover is reported in missing as no_sourced_range: say there is none yet and never fill it in, estimate it or compute it. Repeat only the numbers in the answer and always name the source and the confidence next to them.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'productFamily' => ['type' => 'string', 'enum' => $this->familyCodes(), 'description' => 'The product family code.'],
                'role' => ['type' => 'string', 'enum' => $this->families->registry()['vocabulary']['roles'], 'description' => 'Only this functional role (a template line role), when the person asked about one.'],
            ],
            'required' => ['productFamily'],
            'additionalProperties' => false,
        ];
    }

    public function dataCategories(array $input): array
    {
        return [];
    }

    public function __invoke(array $input, ToolContext $context): array
    {
        $valid = $this->validated($input, ['productFamily' => ['required', 'string', 'max:80'], 'role' => ['nullable', 'string', 'max:40']]);
        $family = ProductFamily::query()->where('code', $valid['productFamily'])->first();

        if ($family === null) {
            return $this->missing([['property' => 'productFamily', 'reason' => 'starting_points.family_unknown']]);
        }

        $found = $this->ranges->forFamily($family, $valid['role'] ?? null);
        $limit = (int) config('starting_points.assistant_row_limit');
        $total = 0;
        $roles = [];
        foreach ($found['roles'] as $group) {
            $rows = [];
            foreach ($group['rows'] as $row) {
                if ($total >= $limit) {
                    break;
                }
                $total++;
                $rows[] = [
                    'materialClass' => $row['material_class'],
                    'context' => $row['context'],
                    'basis' => $row['basis'] === 'vv' ? 'v/v' : 'w/w',
                    'min' => $row['min'],
                    'typical' => $row['typical'],
                    'max' => $row['max'],
                    'confidence' => $row['confidence'],
                    'source' => $row['source']['title'],
                    'sourceUrl' => $row['source']['url'],
                    'retrievedOn' => $row['source']['retrieved_on'],
                    'locator' => $row['locator'],
                    'quote' => $row['quote'],
                    'note' => $row['note'],
                ];
            }
            if ($rows !== []) {
                $roles[] = ['role' => $group['role'], 'ranges' => $rows];
            }
        }

        $formulas = array_map(fn (array $formula): array => [
            'code' => $formula['code'],
            'name' => $formula['name'],
            'basis' => $formula['basis'] === 'vv' ? 'v/v' : 'w/w',
            'importable' => $formula['importable'],
            'lines' => $formula['lines'],
            'confidence' => $formula['confidence'],
            'source' => $formula['source']['title'],
            'retrievedOn' => $formula['source']['retrieved_on'],
            'locator' => $formula['locator'],
            'quote' => $formula['quote'],
        ], $found['formulas']);

        $data = [
            'productFamily' => $family->code,
            'status' => 'suggestion',
            'roles' => $roles,
            'formulas' => $formulas,
            'truncated' => $total >= $limit,
        ];
        $missing = array_map(fn (string $role): array => ['property' => "role:{$role}", 'reason' => 'starting_points.no_sourced_range'], $found['no_sourced_range']);

        return $missing === [] ? $this->answer($data) : $this->missing($missing, $data);
    }

    /** @return list<string> */
    private function familyCodes(): array
    {
        return array_column($this->families->registry()['families'], 'code');
    }
}
