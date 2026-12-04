<?php

namespace App\Services\Compliance;

use App\Models\CosingEntry;
use App\Models\IfraCategory;
use App\Models\IfraStandard;
use App\Support\Compliance\ReferenceRowMapper;
use App\Support\Compliance\ReferenceSettings;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reads the imported CosIng annexes (II, III, V, VI) and IFRA standards as the engine's reference rows (N-03, M-05, N-10). Reads only:
 * the engine turns the rows into rules and judges them; nothing here knows a limit.
 */
final class ReferenceRowsService
{
    /** The annexes that become rules; Annex IV (colourants) is a positive list with no limit to compare. */
    public const RULE_ANNEXES = ['II', 'III', 'V', 'VI'];

    public function __construct(private ReferenceRowMapper $mapper, private ReferenceSettings $settings) {}

    /**
     * What the browser needs to screen a formula whose materials contain these CAS numbers.
     *
     * @param  list<string>  $cas
     * @return array{rows: array{cosing: list<array<string, mixed>>, ifra: list<array<string, mixed>>}, ifraCategories: list<string>, options: array<string, mixed>, cosingFamilyGroups: list<string>}
     */
    public function forCas(array $cas): array
    {
        $cas = array_values(array_unique($cas));
        $literal = '{'.implode(',', array_map(fn (string $number): string => '"'.$number.'"', $cas)).'}';

        $cosing = $this->cosingQuery()->whereRaw('jsonb_exists_any(cas_numbers, ?::text[])', [$literal])->get();
        $ifra = $this->ifraQuery()->whereRaw('jsonb_exists_any(cas_numbers, ?::text[])', [$literal])->get();

        return [
            'rows' => [
                'cosing' => $cosing->map(fn (CosingEntry $entry): array => $this->mapper->cosing($entry))->all(),
                'ifra' => $ifra->map(fn (IfraStandard $standard): array => $this->mapper->ifra($standard))->all(),
            ],
            'ifraCategories' => $this->ifraCategories(),
            'options' => $this->settings->options(),
            'cosingFamilyGroups' => $this->settings->cosingFamilyGroups(),
        ];
    }

    /**
     * Every rule-bearing row (for the coverage summary).
     *
     * @return array{cosing: list<array<string, mixed>>, ifra: list<array<string, mixed>>}
     */
    public function all(): array
    {
        return [
            'cosing' => $this->cosingQuery()->orderBy('annex')->orderBy('entry_key')->get()->map(fn (CosingEntry $entry): array => $this->mapper->cosing($entry))->all(),
            'ifra' => $this->ifraQuery()->orderBy('standard_key')->get()->map(fn (IfraStandard $standard): array => $this->mapper->ifra($standard))->all(),
        ];
    }

    /** @return list<string> The category codes of the imported IFRA categories table, in the guidance's order. */
    public function ifraCategories(): array
    {
        return IfraCategory::query()->whereNull('removed_at')->orderBy('position')->pluck('code')->map(fn ($code): string => (string) $code)->all();
    }

    /** @return Builder<CosingEntry> */
    private function cosingQuery(): Builder
    {
        return CosingEntry::query()->whereIn('annex', self::RULE_ANNEXES)->whereNull('removed_at');
    }

    /** @return Builder<IfraStandard> */
    private function ifraQuery(): Builder
    {
        return IfraStandard::query()->whereNull('removed_at')->with('limits');
    }
}
