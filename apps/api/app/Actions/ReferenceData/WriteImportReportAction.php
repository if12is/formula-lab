<?php

namespace App\Actions\ReferenceData;

use App\Models\ReferenceImport;
use Illuminate\Support\Facades\Storage;

/** Writes the report of one import (counts, what is new, changed or removed, the gaps, the licence and attribution note) as Markdown, next to the raw files. */
final class WriteImportReportAction
{
    /** @return string The path of the report on the reference-data disk. */
    public function __invoke(ReferenceImport $import): string
    {
        $dataset = $import->dataset->value;
        $path = config('reference_data.storage_dir')."/reports/{$dataset}/{$import->retrieved_at->toDateString()}-".substr($import->file_sha256, 0, 8).'.md';
        Storage::disk(config('reference_data.storage_disk'))->put($path, $this->markdown($import));

        return $path;
    }

    private function markdown(ReferenceImport $import): string
    {
        $lines = [
            '# '.__('reference_data.report.title', ['dataset' => $import->dataset->label()]),
            '',
            '- '.__('reference_data.report.source').': '.$import->source_url,
            '- '.__('reference_data.report.retrieved').': '.$import->retrieved_at->toDateString(),
            '- '.__('reference_data.report.version').': '.($import->document_version ?? __('reference_data.report.none')),
            '- '.__('reference_data.report.file').': '.$import->file_name.' ('.$import->file_bytes.' B)',
            '- SHA-256: `'.$import->file_sha256.'`',
            '- '.__('reference_data.report.confidence').': '.config('reference_data.confidence'),
            '',
            '## '.__('reference_data.report.counts'),
            '',
            '- '.__('reference_data.report.rows_read').': '.$import->rows_read,
            '- '.__('reference_data.report.rows_new').': '.$import->rows_new,
            '- '.__('reference_data.report.rows_changed').': '.$import->rows_changed,
            '- '.__('reference_data.report.rows_removed').': '.$import->rows_removed,
            '- '.__('reference_data.report.rows_unchanged').': '.$import->rows_unchanged,
        ];

        foreach (['changed', 'removed', 'returned', 'new'] as $kind) {
            $section = $import->report[$kind] ?? ['count' => 0, 'listed' => []];

            if ($section['count'] === 0) {
                continue;
            }

            $lines[] = '';
            $lines[] = '## '.__("reference_data.report.list_{$kind}", ['count' => $section['count'], 'shown' => count($section['listed'])]);
            $lines[] = '';

            foreach ($section['listed'] as $item) {
                $lines[] = is_array($item) ? '- '.$item['label'].$this->changeSummary($item) : '- '.$item;
            }
        }

        $lines[] = '';
        $lines[] = '## '.__('reference_data.report.gaps');
        $lines[] = '';
        $lines = [...$lines, ...$this->gapLines($import->gaps)];

        if (is_array($import->quality)) {
            $lines = [...$lines, ...$this->qualityLines($import->quality)];
        }

        if ($import->licence_note !== null) {
            $lines[] = '';
            $lines[] = '## '.__('reference_data.report.licence');
            $lines[] = '';
            $lines[] = $import->licence_note;
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * @param  array<string, mixed>  $quality
     * @return list<string>
     */
    private function qualityLines(array $quality): array
    {
        $lines = ['', '## '.__('reference_data.report.quality'), ''];

        if ($quality['previous'] !== null) {
            $lines[] = '- '.__('reference_data.report.quality_previous', ['date' => $quality['previous']['retrieved_at'], 'rows' => $quality['previous']['rows_read'], 'delta' => sprintf('%+d', $quality['previous']['delta_rows_read'])]);
        }

        foreach ($quality['nulls'] as $item) {
            $lines[] = '- '.__('reference_data.report.quality_null', ['field' => $item['field'], 'null' => $item['null'], 'total' => $item['total']]);
        }

        $lines[] = '- '.__('reference_data.report.quality_conflicts', ['count' => $quality['conflicts']['count']]);

        foreach ($quality['conflicts']['listed'] as $conflict) {
            $lines[] = "  - [{$conflict['kind']}] {$conflict['label']}: {$conflict['detail']}";
        }

        return $lines;
    }

    /** @param  array<string, mixed>  $item */
    private function changeSummary(array $item): string
    {
        $parts = [];

        foreach (($item['changes'] ?? []) as $field => $change) {
            $parts[] = "{$field}: ".json_encode($change['old'], JSON_UNESCAPED_UNICODE).' → '.json_encode($change['new'], JSON_UNESCAPED_UNICODE);
        }

        foreach (($item['limits'] ?? []) as $category => $change) {
            $parts[] = "category {$category}: ".json_encode($change['old'], JSON_UNESCAPED_UNICODE).' → '.json_encode($change['new'], JSON_UNESCAPED_UNICODE);
        }

        return $parts === [] ? '' : ' ('.implode('; ', $parts).')';
    }

    /**
     * @param  array<string, mixed>  $gaps
     * @return list<string>
     */
    private function gapLines(array $gaps): array
    {
        $lines = [];

        foreach ($gaps as $code => $value) {
            if (is_array($value)) {
                $lines[] = "- {$code}: ".count($value).($value === [] ? '' : ' ('.implode('; ', array_map('strval', array_slice($value, 0, 20))).(count($value) > 20 ? '; …' : '').')');
            } else {
                $lines[] = "- {$code}: ".(is_bool($value) ? ($value ? 'yes' : 'no') : (string) $value);
            }
        }

        return $lines;
    }
}
