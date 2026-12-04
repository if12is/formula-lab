<?php

namespace App\Services\Compliance;

use App\Models\CosingEntry;
use App\Models\IfraStandard;
use App\Support\Compliance\ReferenceSettings;
use App\Support\Engine\EngineRunner;
use Illuminate\Support\Facades\Cache;

/**
 * How much of the imported CosIng and IFRA data the engine can enforce, and for the rest why not (N-03, M-05, N-10). The engine
 * builds the rules from every row and counts (`reference-rules` script, op coverage); this class only fetches the rows, caches the
 * answer under a key that changes with the data and the settings, and adds the plain facts about the import.
 */
final class ReferenceCoverageService
{
    public function __construct(private ReferenceRowsService $rows, private ReferenceSettings $settings, private EngineRunner $engine) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $coverage = Cache::remember($this->cacheKey(), (int) config('compliance_reference.coverage_cache_seconds'), fn (): array => $this->compute());

        return [
            ...$coverage,
            'settings' => [
                'cosingPercentBasis' => $this->settings->options()['cosingPercentBasis'],
                'ifraPercentBasis' => $this->settings->options()['ifraPercentBasis'],
                'cosingFamilyGroups' => $this->settings->cosingFamilyGroups(),
            ],
            'imports' => $this->imports(),
        ];
    }

    /** @return array<string, mixed> */
    private function compute(): array
    {
        $answer = $this->engine->run('reference-rules', [
            'op' => 'coverage',
            'rows' => $this->rows->all(),
            'options' => [...$this->settings->options(), 'cosingApplies' => true, 'productType' => 'coverage'],
            'sampleLimit' => (int) config('compliance_reference.coverage_samples'),
        ]);

        return (array) ($answer['value'] ?? []);
    }

    private function cacheKey(): string
    {
        return 'compliance.reference.coverage.'.hash('sha256', implode('|', [
            CosingEntry::query()->count(),
            (string) CosingEntry::query()->max('updated_at'),
            IfraStandard::query()->count(),
            (string) IfraStandard::query()->max('updated_at'),
            $this->settings->fingerprint(),
        ]));
    }

    /** @return array{cosing: list<string>, ifra: list<string>} The document versions the rows were read from. */
    private function imports(): array
    {
        $versions = fn ($query): array => $query->whereNull('removed_at')->distinct()->orderBy('document_version')->pluck('document_version')->filter()->map(fn ($v): string => (string) $v)->values()->all();

        return [
            'cosing' => $versions(CosingEntry::query()),
            'ifra' => $versions(IfraStandard::query()),
        ];
    }
}
