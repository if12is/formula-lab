<?php

namespace App\Actions\StartingPoints;

use App\Models\ProductFamily;
use App\Services\StartingPoints\StartingCoverageService;
use App\Support\StartingPoints\StartingPointsData;

/**
 * The markdown source register of the starting points (plan/00-research/09-starting-points-register.md): the sources, every range and
 * formula with its numbers, where in the source they were read, the source's own words and the confidence, and, per family, which template
 * roles still have no sourced range. Rendered from the data file (the source of truth) and the coverage the database reports, in Arabic,
 * so the file in plan/ can be checked against the code by a test.
 */
final class RenderStartingPointsRegisterAction
{
    public function __construct(
        private StartingPointsData $data,
        private StartingCoverageService $coverage,
    ) {}

    public function __invoke(): string
    {
        $t = fn (string $key, array $replace = []): string => (string) __("starting_points.register.{$key}", $replace, 'ar');
        $families = ProductFamily::query()->orderBy('position')->get()->keyBy('code');
        $lines = ['# '.$t('title'), '', $t('intro'), ''];

        $lines[] = '## '.$t('coverage_title');
        $lines[] = '';
        $lines[] = $t('coverage_intro');
        $lines[] = '';
        $lines[] = '| '.implode(' | ', [$t('col_family'), $t('col_sourced'), $t('col_unsourced'), $t('col_ranges'), $t('col_formula')]).' |';
        $lines[] = '| --- | --- | --- | --- | --- |';
        foreach ($this->coverage->coverage() as $row) {
            $unsourced = array_map(fn (string $role): string => __("families.roles.{$role}", [], 'ar'), $row['unsourced_roles']);
            $lines[] = sprintf(
                '| %s (`%s`) | %d / %d | %s | %d | %s |',
                $families[$row['code']]->name_ar,
                $row['code'],
                $row['sourced'],
                $row['roles'],
                $unsourced === [] ? '—' : implode(', ', $unsourced),
                $row['ranges'],
                $row['has_formula'] ? $t('yes') : $t('none'),
            );
        }

        $lines[] = '';
        $lines[] = '## '.$t('sources_title');
        $lines[] = '';
        $lines[] = '| '.implode(' | ', [$t('col_id'), $t('col_title'), $t('col_url'), $t('col_retrieved'), $t('col_confidence')]).' |';
        $lines[] = '| --- | --- | --- | --- | --- |';
        foreach ($this->data->sources() as $source) {
            $lines[] = sprintf('| `%s` | %s | %s | %s | %s |', $source['id'], $this->cell($source['title']), $source['url'], $source['retrievedOn'], __("enums.confidence.{$source['confidence']}", [], 'ar'));
        }

        foreach ($this->data->sources() as $source) {
            $ranges = array_values(array_filter($this->data->ranges(), fn (array $range): bool => $range['sourceId'] === $source['id']));
            if ($ranges === []) {
                continue;
            }

            $lines[] = '';
            $lines[] = '## '.$t('ranges_title', ['source' => $source['id']]);
            $lines[] = '';
            $lines[] = '| '.implode(' | ', [$t('col_id'), $t('col_applies'), $t('col_role'), $t('col_class'), $t('col_context'), $t('col_basis'), $t('col_min'), $t('col_typical'), $t('col_max'), $t('col_locator'), $t('col_quote')]).' |';
            $lines[] = '| '.implode(' | ', array_fill(0, 11, '---')).' |';
            foreach ($ranges as $range) {
                $lines[] = sprintf(
                    '| `%s` | %s | %s | %s | %s | %s | %s | %s | %s | %s | %s |',
                    $range['id'],
                    $this->scope($range['scope']),
                    __("families.roles.{$range['role']}", [], 'ar'),
                    $this->cell($range['materialClass'] ?? '—'),
                    __("starting_points.contexts.{$range['context']}", [], 'ar'),
                    $range['basis'],
                    $range['min'] ?? '—',
                    $range['typical'] ?? '—',
                    $range['max'] ?? '—',
                    $this->cell($range['locator']),
                    $this->cell($range['quote']),
                );
            }
        }

        $lines[] = '';
        $lines[] = '## '.$t('formulas_title');
        $lines[] = '';
        foreach ($this->data->formulas() as $formula) {
            $lines[] = '### '.$formula['name']['en'].' (`'.$formula['code'].'`)';
            $lines[] = '';
            $lines[] = '- '.$t('formula_family').': `'.$formula['familyCode'].'` — '.$t('formula_basis').': '.$formula['basis'].' — '.$t('formula_importable').': '.($formula['importable'] ? $t('yes') : $t('no').' ('.$formula['notImportableReason'].')');
            $lines[] = '- '.$t('formula_source').': `'.$formula['sourceId'].'` — '.$formula['locator'].' — '.__("enums.confidence.{$formula['confidence']}", [], 'ar');
            $lines[] = '- '.$t('formula_quote').': '.$this->cell($formula['quote']);
            foreach ($formula['lines'] as $line) {
                $lines[] = '  - '.__("families.roles.{$line['role']}", [], 'ar').' ('.($line['materialClass'] ?? '—').'): '.($line['qs'] ? $t('balance') : $line['percent']);
            }
            foreach ($formula['extraLines'] as $extra) {
                $lines[] = '  - '.$extra['name'].': '.$extra['percent'].' '.$extra['basis'].' — '.$this->cell($extra['note']);
            }
            if ($formula['note'] !== null) {
                $lines[] = '- '.$t('formula_note').': '.$this->cell($formula['note']);
            }
            $lines[] = '';
        }

        return implode("\n", $lines)."\n";
    }

    /** @param  array{families?: list<string>, groups?: list<string>}  $scope */
    private function scope(array $scope): string
    {
        return implode(', ', [...array_map(fn (string $family): string => "`{$family}`", $scope['families'] ?? []), ...array_map(fn (string $group): string => '`'.$group.'`*', $scope['groups'] ?? [])]);
    }

    /** One line of a table cell: no pipes or newlines. */
    private function cell(string $text): string
    {
        return trim(str_replace(['|', "\r", "\n"], ['\\|', ' ', ' '], $text));
    }
}
