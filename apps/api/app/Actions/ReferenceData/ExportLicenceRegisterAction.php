<?php

namespace App\Actions\ReferenceData;

use App\Enums\ReferenceData\LicenceExportFormat;
use App\Services\ReferenceData\LicenceRegisterService;

/** E-12: the licence register as a file (CSV, Markdown or JSON) with the same entries the screen shows; nothing is left out and nothing is filled in. */
final class ExportLicenceRegisterAction
{
    private const COLUMNS = ['key', 'source', 'dataset', 'publisher', 'url', 'licence', 'share_alike', 'ships_data', 'ships_note', 'attribution', 'verified', 'confidence', 'status', 'version', 'retrieved_on', 'rows_read', 'statement'];

    public function __construct(private LicenceRegisterService $register) {}

    public function __invoke(LicenceExportFormat $format): string
    {
        $entries = $this->register->entries();

        return match ($format) {
            LicenceExportFormat::Json => json_encode(array_map(fn (array $entry): array => array_intersect_key($entry, array_flip(self::COLUMNS)), $entries), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n",
            LicenceExportFormat::Csv => $this->csv($entries),
            LicenceExportFormat::Markdown => $this->markdown($entries),
        };
    }

    /** @param  list<array<string, mixed>>  $entries */
    private function csv(array $entries): string
    {
        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, self::COLUMNS, ',', '"', '');

        foreach ($entries as $entry) {
            fputcsv($stream, array_map(fn (string $column): string => $this->cell($entry[$column] ?? null), self::COLUMNS), ',', '"', '');
        }

        rewind($stream);

        return "\xEF\xBB\xBF".stream_get_contents($stream);
    }

    /** @param  list<array<string, mixed>>  $entries */
    private function markdown(array $entries): string
    {
        $lines = ['# '.__('reference_data.licences.document_title'), '', __('reference_data.licences.document_intro'), ''];

        foreach ($entries as $entry) {
            $lines[] = "## {$entry['source']}";
            $lines[] = '';
            $lines[] = '- '.__('reference_data.licences.columns.kind').': '.__('reference_data.licences.kind.'.($entry['dataset'] === null ? 'planned' : 'importer'));
            $lines[] = '- '.__('reference_data.licences.columns.publisher').': '.($entry['publisher'] ?? '-').($entry['url'] !== null ? " ({$entry['url']})" : '');
            $lines[] = '- '.__('reference_data.licences.columns.licence').': '.($entry['licence'] ?? __('reference_data.licences.not_read'));
            $lines[] = '- '.__('reference_data.licences.columns.share_alike').': '.($entry['share_alike'] === null ? __('reference_data.licences.unknown') : __('reference_data.licences.'.($entry['share_alike'] ? 'yes' : 'no')));
            $lines[] = '- '.__('reference_data.licences.columns.ships').': '.__('reference_data.licences.'.($entry['ships_data'] ? 'yes' : 'no')).($entry['ships_note'] !== null ? ' ('.$entry['ships_note'].')' : '');
            $lines[] = '- '.__('reference_data.licences.columns.attribution').': '.$entry['attribution'];
            $lines[] = '- '.__('reference_data.licences.columns.verified').': '.__('reference_data.licences.'.($entry['verified'] ? 'yes' : 'no'));
            $lines[] = '- '.__('reference_data.licences.columns.statement').': '.($entry['statement'] ?? '-');
            $lines[] = '';
        }

        return implode("\n", $lines);
    }

    private function cell(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'yes' : 'no',
            default => (string) $value,
        };
    }
}
