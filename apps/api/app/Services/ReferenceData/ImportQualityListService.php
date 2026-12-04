<?php

namespace App\Services\ReferenceData;

use App\Enums\ReferenceData\ReferenceDataset;
use App\Http\Filters\ListQuery;
use App\Models\ReferenceImport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** E-11: every import with its quality report (new/changed/removed, empty fields, conflicts with data already stored). */
final class ImportQualityListService
{
    /** How many conflicts / changes each row carries to the screen; the stored report and the Markdown file have them all. */
    private const SHOWN = 20;

    /** @return array<string, mixed> */
    public function list(Request $request): array
    {
        return ListQuery::for(ReferenceImport::query(), $request)
            ->search(['file_name', 'document_version'], 'reference_data.quality.search_placeholder')
            ->select('dataset', ReferenceDataset::class, labelKey: 'reference_data.quality.filters.dataset')
            ->select('attention', [
                ['value' => 'yes', 'labelKey' => 'reference_data.quality.attention.yes'],
                ['value' => 'no', 'labelKey' => 'reference_data.quality.attention.no'],
            ], labelKey: 'reference_data.quality.filters.attention', using: fn (Builder $query, string $value): Builder => $query->whereRaw("(quality->>'needs_attention') = ?", [$value === 'yes' ? 'true' : 'false']))
            ->select('conflicts', [
                ['value' => 'with', 'labelKey' => 'reference_data.quality.conflicts.with'],
                ['value' => 'without', 'labelKey' => 'reference_data.quality.conflicts.without'],
            ], labelKey: 'reference_data.quality.filters.conflicts', using: fn (Builder $query, string $value): Builder => $query->whereRaw("(quality->'conflicts'->>'count')::int ".($value === 'with' ? '>' : '=').' 0'))
            ->dateRange('imported', 'created_at', 'reference_data.quality.filters.imported')
            ->sortable(['imported' => 'created_at', 'dataset' => 'dataset', 'read' => 'rows_read', 'changed' => 'rows_changed'], default: 'imported', direction: 'desc', labelPrefix: 'reference_data.quality.sorts')
            ->perPage(10, [10, 25, 50])
            ->paginate(fn (ReferenceImport $import): array => [
                'id' => $import->getKey(),
                'dataset' => $import->dataset->value,
                'label' => $import->dataset->label(),
                'version' => $import->document_version,
                'retrieved_on' => $import->retrieved_at->toDateString(),
                'imported_at' => $import->created_at?->toDateTimeString(),
                'file_name' => $import->file_name,
                'file_sha256' => $import->file_sha256,
                'counts' => ['read' => $import->rows_read, 'new' => $import->rows_new, 'changed' => $import->rows_changed, 'removed' => $import->rows_removed, 'unchanged' => $import->rows_unchanged],
                'gaps' => $this->gaps($import->gaps),
                'quality' => $this->quality($import->quality),
                'changed' => $this->shown($import->report['changed'] ?? null),
                'removed' => $this->shown($import->report['removed'] ?? null),
                'new' => $this->shown($import->report['new'] ?? null),
            ]);
    }

    /**
     * @param  array<string, mixed>|null  $quality
     * @return array<string, mixed>|null
     */
    private function quality(?array $quality): ?array
    {
        if ($quality === null) {
            return null;
        }

        $quality['conflicts']['listed'] = array_slice($quality['conflicts']['listed'], 0, self::SHOWN);

        return $quality;
    }

    /**
     * @param  array<string, mixed>  $gaps
     * @return list<array{code: string, count: int}>
     */
    private function gaps(array $gaps): array
    {
        $rows = [];

        foreach ($gaps as $code => $value) {
            $count = is_array($value) ? count($value) : (is_bool($value) ? (int) $value : (int) $value);

            if ($count > 0) {
                $rows[] = ['code' => (string) $code, 'count' => $count];
            }
        }

        return $rows;
    }

    /**
     * @param  array{count: int, listed: list<mixed>}|null  $section
     * @return array{count: int, listed: list<string>}
     */
    private function shown(?array $section): array
    {
        return [
            'count' => (int) ($section['count'] ?? 0),
            'listed' => array_map(fn (mixed $item): string => is_array($item) ? (string) $item['label'] : (string) $item, array_slice($section['listed'] ?? [], 0, self::SHOWN)),
        ];
    }
}
