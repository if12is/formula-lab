<?php

namespace App\Services\UsageRanges;

use App\Models\UsageRangeImport;
use Illuminate\Http\Request;

/** The reported-usage-ranges page: the list, where the numbers came from (latest import, in the shape the reference-data source panel shows) and the licence note. */
final class UsageRangePageService
{
    public function __construct(private UsageRangeListService $list) {}

    /** @return array<string, mixed> */
    public function page(Request $request): array
    {
        $import = UsageRangeImport::query()->where('dataset', config('usage_ranges.dataset'))->latest('created_at')->first();

        return [
            'list' => $this->list->list($request),
            'sources' => $import === null ? [] : [[
                'dataset' => 'cpdat',
                'label' => __('usage_ranges.dataset_label'),
                'version' => $import->document_version,
                'retrieved_on' => $import->retrieved_at->toDateString(),
                'imported_at' => $import->created_at?->toDateTimeString(),
                'file_name' => $import->file_name,
                'file_sha256' => $import->file_sha256,
                'rows_read' => $import->rows_used,
                'rows_new' => $import->groups_new,
                'rows_changed' => $import->groups_changed,
                'rows_removed' => $import->groups_removed,
                'url' => str_starts_with($import->source_url, 'http') ? $import->source_url : null,
                'from_local_file' => str_starts_with($import->source_url, 'local-file:'),
                'confidence' => (string) config('usage_ranges.confidence'),
            ]],
            'excluded' => $import === null ? [] : collect($import->rows_excluded)->map(fn (int $count, string $reason): array => ['reason' => $reason, 'count' => $count])->values()->all(),
            'rows' => $import === null ? null : ['read' => $import->rows_read, 'in_scope' => $import->rows_in_scope, 'used' => $import->rows_used],
            'licence' => config('usage_ranges.licence'),
            'importCommand' => 'php artisan etl:cpdat',
            'urls' => ['startingPoints' => route('starting-points.index', [], false)],
        ];
    }
}
