<?php

namespace App\Services\DataQa;

use App\Enums\DataQa\DataQaCheck;
use App\Enums\DataQa\DataQaDecisionKind;
use App\Enums\DataQa\DataQaFindingStatus;
use App\Enums\DataQa\DataQaFixKind;
use App\Enums\DataQa\DataQaSeverity;
use App\Http\Filters\ListQuery;
use App\Models\DataQaDecision;
use App\Models\DataQaFinding;
use App\Support\DataQa\FindingText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Read side of the data cleaning review screen: every finding with its material, status (derived from the decision and the scan), words and history; filtered, sorted and paginated. */
final class DataQaListService
{
    public function __construct(private readonly FindingText $text) {}

    /**
     * The whole `list` prop for /data-qa.
     *
     * @return array<string, mixed>
     */
    public function list(Request $request, string $materialOptionsUrl): array
    {
        $options = fn (string $enum, string $prefix): array => array_map(fn ($case): array => ['value' => $case->value, 'labelKey' => "enums.{$prefix}.{$case->value}"], $enum::cases());

        $list = ListQuery::for($this->listing(), $request)
            ->search(['material_name', 'property'], 'data_qa.search_placeholder')
            ->select('check', $options(DataQaCheck::class, 'data_qa_check'), labelKey: 'data_qa.filters.check')
            ->select('severity', $options(DataQaSeverity::class, 'data_qa_severity'), labelKey: 'data_qa.filters.severity')
            ->select('status', $options(DataQaFindingStatus::class, 'data_qa_finding_status'), labelKey: 'data_qa.filters.status')
            ->select('trade_material_id', optionsUrl: $materialOptionsUrl, labelKey: 'data_qa.filters.material')
            ->select('property', $this->propertyOptions(), labelKey: 'data_qa.filters.property')
            ->dateRange('last_seen_at', labelKey: 'data_qa.filters.last_seen_at')
            ->sortable(['severity' => 'severity_rank', 'material' => 'material_name', 'check', 'status', 'seen' => 'last_seen_at'], default: 'severity', direction: 'asc', labelPrefix: 'data_qa.sorts')
            ->perPage((int) config('data_qa.list_per_page'), [10, 25, 50, 100])
            ->paginate(fn (DataQaFinding $finding): array => [
                ...$finding->getAttributes(),
                'facts' => $finding->facts,
                'refs' => $finding->refs,
                'fix' => $finding->fix,
                'material_name' => $finding->getAttribute('material_name'),
                'status' => $finding->getAttribute('status'),
            ]);

        $decisions = DataQaDecision::query()->with('user')->whereIn('fingerprint', array_column($list['rows'], 'fingerprint'))->get()->keyBy('fingerprint');
        $list['rows'] = array_map(fn (array $row): array => $this->row($row, $decisions->get($row['fingerprint'])), $list['rows']);

        return $list;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function row(array $row, ?DataQaDecision $decision): array
    {
        $facts = (array) $row['facts'];
        $fix = $row['fix'] === null ? null : (array) $row['fix'];

        return [
            'id' => $row['id'],
            'fingerprint' => $row['fingerprint'],
            'material_id' => $row['trade_material_id'],
            'material_name' => $row['material_name'],
            'material_href' => route('materials.show', $row['trade_material_id'], false),
            'check' => $row['check'],
            'severity' => $row['severity'],
            'property' => $row['property'],
            'property_label' => $this->text->propertyLabel($row['property']),
            'status' => $row['status'],
            'explanation' => $this->text->explanation($row['check'], $row['property'], $facts),
            'facts' => $facts,
            'refs' => (array) $row['refs'],
            'fix' => $fix === null ? null : ['kind' => DataQaFixKind::from($fix['kind'])->value, 'text' => $this->text->fix($fix)],
            'first_seen_at' => $this->iso($row['first_seen_at']),
            'last_seen_at' => $this->iso($row['last_seen_at']),
            'decision' => $decision === null ? null : [
                'kind' => $decision->decision->value,
                'reason' => $decision->reason,
                'at' => $decision->occurred_at->toIso8601String(),
                'by' => $decision->user?->name,
                'applied' => $decision->applied !== null && $decision->decision === DataQaDecisionKind::Accept,
            ],
        ];
    }

    private function iso(mixed $value): ?string
    {
        return $value === null ? null : Carbon::parse((string) $value)->toIso8601String();
    }

    /** @return Builder<DataQaFinding> */
    private function listing(): Builder
    {
        $accepted = DataQaDecisionKind::Accept->value;
        $rejected = DataQaDecisionKind::Reject->value;
        $derived = DataQaFinding::query()
            ->select('data_qa_findings.*')
            ->selectRaw('trade_materials.trade_name as material_name')
            ->selectRaw("case data_qa_findings.severity when 'error' then 0 when 'warning' then 1 else 2 end as severity_rank")
            ->selectRaw("case (select d.decision from data_qa_decisions d where d.fingerprint = data_qa_findings.fingerprint limit 1) when '{$accepted}' then 'accepted' when '{$rejected}' then 'rejected' else (case when data_qa_findings.resolved_at is null then 'open' else 'resolved' end) end as status")
            ->join('trade_materials', 'trade_materials.id', '=', 'data_qa_findings.trade_material_id');

        return DataQaFinding::query()->fromSub($derived, 'data_qa_findings');
    }

    /** @return list<array{value: string, labelKey: string}> */
    private function propertyOptions(): array
    {
        return array_map(fn (string $key): array => ['value' => $key, 'labelKey' => (string) config("properties.{$key}.label_key")], array_keys((array) config('properties')));
    }
}
