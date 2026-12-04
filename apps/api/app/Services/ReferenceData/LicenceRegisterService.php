<?php

namespace App\Services\ReferenceData;

use App\Enums\ReferenceData\ReferenceDataset;
use App\Http\Filters\ListQuery;
use App\Models\EtlRun;
use App\Models\ReferenceImport;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * E-12: the licence register. One entry per imported dataset (config/reference_data.php `licences` + `licence_sources`) plus the sources the plan names
 * that have no importer yet (`planned_licences`): publisher, licence, the attribution text to show, whether the licence is share-alike, whether the data
 * ships beyond the install's database, and what was actually read from the publisher (`verified`). A licence nobody has read is null, never assumed.
 * The list is small and fixed, so it is filtered in memory with the same whitelist and query-string contract as every other list (ListQuery).
 */
final class LicenceRegisterService
{
    /** @return list<array<string, mixed>> Every entry, imported datasets first, with what was last imported. */
    public function entries(): array
    {
        $entries = [];
        $latest = ReferenceImport::query()->latest('created_at')->get()->unique(fn (ReferenceImport $import): string => $import->dataset->value)->keyBy(fn (ReferenceImport $import): string => $import->dataset->value);

        foreach (ReferenceDataset::cases() as $dataset) {
            $licence = (array) config('reference_data.licences.'.$dataset->licenceKey());
            $import = $latest->get($dataset->value);
            $entries[] = $this->entry($dataset->value, $dataset->label(), $licence, $import === null ? 'not_imported' : 'imported') + [
                'version' => $import?->document_version,
                'retrieved_on' => $import?->retrieved_at->toDateString(),
                'rows_read' => $import?->rows_read,
                'task' => null,
            ];
        }

        foreach ((array) config('reference_data.planned_licences') as $key => $licence) {
            $entries[] = $this->entry($key, $licence['source'], $licence, 'planned') + ['version' => null, 'retrieved_on' => null, 'rows_read' => null, 'task' => $licence['task'] ?? null];
        }

        return $entries;
    }

    /** @return array<string, mixed> The `list` prop of the licences tab. */
    public function list(Request $request): array
    {
        $query = $this->query($request);
        $applied = $query->applied();
        $rows = collect($this->entries())->filter(fn (array $entry): bool => $this->matches($entry, $applied))->values();

        $direction = $applied['dir'] === 'desc' ? -1 : 1;
        $sorted = $rows->sort(fn (array $a, array $b): int => $direction * strnatcasecmp((string) ($a[$applied['sort']] ?? ''), (string) ($b[$applied['sort']] ?? '')))->values();
        $page = new LengthAwarePaginator($sorted->forPage($applied['page'], $applied['per'])->values(), $sorted->count(), $applied['per'], $applied['page']);

        return [
            'rows' => $page->items(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem()],
            'schema' => $query->schema(),
            'applied' => $applied,
        ];
    }

    /** The query description (whitelist, schema, defaults); never executed: the rows are filtered in memory. */
    private function query(Request $request): ListQuery
    {
        $yesNo = [['value' => 'yes', 'labelKey' => 'reference_data.licences.yes'], ['value' => 'no', 'labelKey' => 'reference_data.licences.no']];

        return ListQuery::for(EtlRun::query(), $request)
            ->search(['source'], 'reference_data.licences.search_placeholder')
            ->select('status', [
                ['value' => 'imported', 'labelKey' => 'reference_data.licences.status.imported'],
                ['value' => 'not_imported', 'labelKey' => 'reference_data.licences.status.not_imported'],
                ['value' => 'planned', 'labelKey' => 'reference_data.licences.status.planned'],
            ], column: 'status', labelKey: 'reference_data.licences.filters.status')
            ->select('share_alike', [...$yesNo, ['value' => 'unknown', 'labelKey' => 'reference_data.licences.unknown']], column: 'share_alike', labelKey: 'reference_data.licences.filters.share_alike')
            ->select('ships', $yesNo, column: 'ships_data', labelKey: 'reference_data.licences.filters.ships')
            ->select('verified', $yesNo, column: 'verified', labelKey: 'reference_data.licences.filters.verified')
            ->sortable(['source' => 'source', 'status' => 'status', 'licence' => 'licence'], default: 'source', labelPrefix: 'reference_data.licences.sorts')
            ->perPage(25, [10, 25, 50, 100]);
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  array<string, mixed>  $applied
     */
    private function matches(array $entry, array $applied): bool
    {
        foreach (preg_split('/\s+/', mb_strtolower($applied['search']), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $haystack = mb_strtolower(implode(' ', [$entry['source'], $entry['publisher'], $entry['licence'] ?? '', $entry['attribution'], $entry['dataset'] ?? '']));

            if (! str_contains($haystack, $word)) {
                return false;
            }
        }

        $filters = $applied['filters'];
        $shareAlike = $entry['share_alike'] === null ? 'unknown' : ($entry['share_alike'] ? 'yes' : 'no');

        return ($filters['status'] ?? $entry['status']) === $entry['status']
            && ($filters['share_alike'] ?? $shareAlike) === $shareAlike
            && ($filters['ships'] ?? ($entry['ships_data'] ? 'yes' : 'no')) === ($entry['ships_data'] ? 'yes' : 'no')
            && ($filters['verified'] ?? ($entry['verified'] ? 'yes' : 'no')) === ($entry['verified'] ? 'yes' : 'no');
    }

    /**
     * @param  array<string, mixed>  $licence
     * @return array<string, mixed>
     */
    private function entry(string $key, string $label, array $licence, string $status): array
    {
        return [
            'key' => $key,
            'dataset' => $status === 'planned' ? null : $key,
            'source' => $label,
            'publisher' => $licence['publisher'] ?? null,
            'url' => $licence['url'] ?? null,
            'licence' => $licence['licence'] ?? null,
            'attribution' => $licence['attribution'] ?? '',
            'share_alike' => $licence['share_alike'] ?? null,
            'ships_data' => (bool) ($licence['ships_data'] ?? false),
            'ships_note' => $licence['ships_note'] ?? null,
            'statement' => $licence['statement'] ?? null,
            'verified' => (bool) ($licence['verified'] ?? false),
            'confidence' => $licence['confidence'] ?? null,
            'status' => $status,
        ];
    }
}
