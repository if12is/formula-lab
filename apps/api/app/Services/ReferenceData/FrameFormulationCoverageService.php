<?php

namespace App\Services\ReferenceData;

use App\Enums\ReferenceData\ReferenceDataset;
use App\Models\FrameFormulationLimit;
use App\Models\ReferenceImport;

/**
 * E-03 coverage for M-04 (reference only): how many of the formulations the UK index lists were read (by product category, from the last import's
 * gaps), and which Formula Lab families have a candidate formulation that is actually stored (config/frame_formulation_families.php).
 */
final class FrameFormulationCoverageService
{
    /**
     * @return array{imported: bool, listed: int, read: int, categories: list<array{code: string, name: string, listed: int, read: int}>, families: list<array{code: string, name: string, basis: string, formulations: list<array{code: string, stored: bool}>, covered: bool}>, familiesCovered: int, familiesTotal: int}
     */
    public function coverage(): array
    {
        $import = ReferenceImport::query()->where('dataset', ReferenceDataset::FrameFormulations)->newestFirst()->first();
        $categories = [];

        foreach ((array) ($import?->gaps['coverage_by_category'] ?? []) as $line) {
            [$code, $name, $listed, $read] = array_pad(explode('|', (string) $line), 4, '');
            $categories[] = ['code' => $code, 'name' => $name, 'listed' => (int) $listed, 'read' => (int) $read];
        }

        $registry = $this->registry();
        $stored = FrameFormulationLimit::query()->whereNull('removed_at')->distinct()->pluck('formulation_code')->flip();
        $families = [];

        foreach ((array) config('frame_formulation_families.families') as $code => $family) {
            $formulations = array_map(fn (string $formulation): array => ['code' => $formulation, 'stored' => $stored->has($formulation)], $family['formulations']);
            $families[] = ['code' => $code, 'name' => $registry['names'][$code] ?? $code, 'basis' => $family['basis'], 'formulations' => $formulations, 'covered' => in_array(true, array_column($formulations, 'stored'), true)];
        }

        return [
            'imported' => $import !== null,
            'listed' => (int) ($import?->gaps['formulations_listed'] ?? 0),
            'read' => (int) ($import?->gaps['formulations_read'] ?? 0),
            'categories' => $categories,
            'families' => $families,
            'familiesCovered' => count(array_filter($families, fn (array $family): bool => $family['covered'])),
            'familiesTotal' => $registry['total'],
        ];
    }

    /** @return array{total: int, names: array<string, string>} The families of the product-family file (all groups): the denominator of the coverage, and their names in the current language. */
    private function registry(): array
    {
        $path = (string) config('families.registry_path');
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        $names = [];

        foreach ((array) ($data['families'] ?? []) as $family) {
            $names[$family['code']] = (string) ($family['name'][app()->getLocale()] ?? $family['name']['en'] ?? $family['code']);
        }

        return ['total' => count($names), 'names' => $names];
    }
}
