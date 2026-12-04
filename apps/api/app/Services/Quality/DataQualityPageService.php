<?php

namespace App\Services\Quality;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Enums\Confidence;
use App\Enums\FieldGroup;
use App\Enums\Quality\DataQualityCalc;
use App\Enums\Quality\UsageValueKind;
use App\Exceptions\Domain\EngineException;
use App\Http\Filters\ListQuery;
use App\Models\DataQualityRun;
use App\Models\DataQualityUse;
use App\Models\Formula;
use App\Models\User;
use App\Services\Landed\DeliveredCoverageService;
use App\Services\Quality\Usage\FormulaVersionUsageSource;
use App\Services\Security\FieldVisibilityService;
use App\Support\Engine\QualityEngine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Read side of the data-quality page (X-01): the newest snapshot, the share of each confidence level among the values the calculations used (counted
 * by SQL, worked out by the engine) per product family and per calculation, and the list of the values themselves to drill down to, filtered and
 * sorted, each with the link that fixes it. The calculations that read cost data are left out for a role that does not see cost (U-07); nothing here
 * is a price.
 */
final class DataQualityPageService
{
    /** The pseudo-levels the drill-down filter adds to the seven confidence levels. */
    private const LEVEL_UNKNOWN = 'unknown';

    private const LEVEL_MISSING = 'missing';

    /** Every value that is not L1 or L2 (unknown ones included): what is left to improve. */
    private const LEVEL_BELOW_L2 = 'below_l2';

    public function __construct(
        private readonly EnsureDefaultTenantAction $ensureDefaultTenant,
        private readonly FieldVisibilityService $visibility,
        private readonly QualityEngine $engine,
        private readonly FormulaVersionUsageSource $versions,
        private readonly FamilyOptions $familyOptions,
        private readonly MeasurementReasons $reasons,
        private readonly DeliveredCoverageService $coverage,
    ) {}

    /**
     * @return array<string, mixed>
     *
     * @throws EngineException When the engine cannot work out the shares.
     */
    public function page(Request $request, ?User $user): array
    {
        $tenantId = (string) ($this->ensureDefaultTenant)()->getKey();
        $seesCost = $this->visibility->allows($user, FieldGroup::Cost);
        $run = DataQualityRun::query()->with('taker')->where('tenant_id', $tenantId)->orderByDesc('taken_at')->orderByDesc('id')->first();
        $calcs = array_values(array_filter(DataQualityCalc::cases(), fn (DataQualityCalc $calc): bool => $seesCost || ! $calc->isCostData()));
        $base = [
            'snapshot' => $run === null ? null : [
                'id' => $run->getKey(),
                'taken_at' => $run->taken_at->toIso8601String(),
                'taken_by' => $run->taker?->name,
                'uses_count' => $run->uses_count,
                'formulas_count' => $run->formulas_count,
                'input_hash' => $run->input_hash,
                'engine_version' => $run->engine_version,
            ],
            'urls' => ['snapshot' => route('data-quality.snapshot', [], false)],
            // F-13: live, not part of the snapshot. Cost data, so only for a role that sees cost.
            'coverage' => $seesCost ? $this->coverage->report() : null,
            'calcs' => array_map(fn (DataQualityCalc $calc): array => ['value' => $calc->value, 'label' => $calc->label()], $calcs),
            'levels' => array_map(fn (Confidence $level): array => ['value' => $level->value, 'label' => $level->label()], Confidence::cases()),
        ];
        if ($run === null) {
            return [...$base, 'summary' => null, 'list' => null, 'unrecorded_versions' => null];
        }

        $uses = DataQualityUse::query()->where('run_id', $run->getKey())->whereIn('calc', array_map(fn (DataQualityCalc $calc): string => $calc->value, $calcs));
        $families = $this->families($uses);

        return [
            ...$base,
            'summary' => $this->summary($uses, $request, $families, $calcs),
            'list' => $this->list($uses, $request, $families, $calcs),
            'unrecorded_versions' => $seesCost ? $this->versions->unrecordedCount(Formula::query()->where('tenant_id', $tenantId)->get()) : null,
        ];
    }

    /**
     * @param  Builder<DataQualityUse>  $uses
     * @return list<array{value: string, label: string}>
     */
    private function families(Builder $uses): array
    {
        return $this->familyOptions->forCodes((clone $uses)->distinct()->orderBy('family')->pluck('family')->all());
    }

    /**
     * The shares of the values in view: the product family and calculation filters narrow them, the engine says what they add up to.
     *
     * @param  Builder<DataQualityUse>  $uses
     * @param  list<array{value: string, label: string}>  $families
     * @param  list<DataQualityCalc>  $calcs
     * @return array<string, mixed>
     *
     * @throws EngineException
     */
    private function summary(Builder $uses, Request $request, array $families, array $calcs): array
    {
        $family = $this->chosen($request->query('family'), array_column($families, 'value'));
        $calc = $this->chosen($request->query('calc'), array_map(fn (DataQualityCalc $case): string => $case->value, $calcs));
        $rows = (clone $uses)
            ->when($family !== null, fn (Builder $query) => $query->where('family', $family))
            ->when($calc !== null, fn (Builder $query) => $query->where('calc', $calc))
            ->selectRaw('family as "group", calc, confidence, status, count(*)::text as count')
            ->groupBy('family', 'calc', 'confidence', 'status')
            ->orderBy('family')->orderBy('calc')->orderBy('confidence')->orderBy('status')
            ->get()
            ->map(fn (DataQualityUse $row): array => [
                'group' => (string) $row->getAttribute('group'),
                'calc' => (string) $row->getRawOriginal('calc'),
                'confidence' => $row->getRawOriginal('confidence'),
                'status' => (string) $row->getRawOriginal('status'),
                'count' => (string) $row->getAttribute('count'),
            ])->all();

        $answer = $this->engine->dataQuality($rows);
        if (! $answer['ok'] || ! isset($answer['value'])) {
            throw EngineException::invalidInput('data-quality');
        }
        $report = $answer['value'];
        $labels = array_column($families, 'label', 'value');
        $calcLabels = collect($calcs)->mapWithKeys(fn (DataQualityCalc $case): array => [$case->value => $case->label()])->all();

        return [
            'overall' => $report['overall'],
            'by_family' => collect($report['byGroup'])->map(fn (array $shares, string $key): array => ['key' => $key, 'label' => $labels[$key] ?? $key, ...$shares])->values()->all(),
            'by_calc' => collect($report['byCalc'])->map(fn (array $shares, string $key): array => ['key' => $key, 'label' => $calcLabels[$key] ?? $key, ...$shares])->values()->all(),
            'input_hash' => $report['inputHash'],
            'filter' => ['family' => $family, 'calc' => $calc],
        ];
    }

    /**
     * The values themselves: every one a calculation read, with where it came from, its level and the link that fixes it. Unknown and missing ones
     * come first, then the weakest levels.
     *
     * @param  Builder<DataQualityUse>  $uses
     * @param  list<array{value: string, label: string}>  $families
     * @param  list<DataQualityCalc>  $calcs
     * @return array<string, mixed>
     */
    private function list(Builder $uses, Request $request, array $families, array $calcs): array
    {
        return ListQuery::for(clone $uses, $request)
            ->search(['subject_label', 'entity_label', 'source_title'], 'data_quality.search_placeholder')
            ->select('family', $families, labelKey: 'data_quality.filters.family')
            ->select('calc', array_map(fn (DataQualityCalc $calc): array => ['value' => $calc->value, 'label' => $calc->label()], $calcs), labelKey: 'data_quality.filters.calc')
            ->select('level', $this->levelOptions(), labelKey: 'data_quality.filters.level', using: fn (Builder $query, string $level) => $this->applyLevel($query, $level))
            ->select('kind', UsageValueKind::class, column: 'value_kind', labelKey: 'data_quality.filters.kind')
            ->sortable(['confidence', 'family', 'subject' => 'subject_label', 'entity' => 'entity_label', 'calc', 'kind' => 'value_kind'], default: 'confidence', direction: 'desc', labelPrefix: 'data_quality.sorts')
            ->perPage(25, [10, 25, 50, 100])
            ->paginate(fn (DataQualityUse $use): array => [
                'id' => $use->getKey(),
                'calc' => $use->calc->value,
                'family' => $use->family,
                'subject' => $use->subject_label,
                'kind' => $use->value_kind->value,
                'entity' => $use->entity_label,
                'property' => $use->property,
                'source' => $use->source_title,
                'confidence' => $use->confidence?->value,
                'status' => $use->status->value,
                'reason' => $this->reasons->text($use->reason),
                'fix_url' => $use->fix_url,
            ]);
    }

    /** @return list<array{value: string, label: string}> */
    private function levelOptions(): array
    {
        return [
            ...array_map(fn (Confidence $level): array => ['value' => $level->value, 'label' => $level->label()], Confidence::cases()),
            ['value' => self::LEVEL_UNKNOWN, 'label' => __('data_quality.levels.unknown')],
            ['value' => self::LEVEL_MISSING, 'label' => __('data_quality.levels.missing')],
            ['value' => self::LEVEL_BELOW_L2, 'label' => __('data_quality.levels.below_l2')],
        ];
    }

    /** @param  Builder<DataQualityUse>  $query */
    private function applyLevel(Builder $query, string $level): void
    {
        match ($level) {
            self::LEVEL_UNKNOWN => $query->where('status', 'unknown'),
            self::LEVEL_MISSING => $query->where('status', 'missing'),
            self::LEVEL_BELOW_L2 => $query->where(fn (Builder $group) => $group->where('status', '<>', 'missing')->where(fn (Builder $inner) => $inner->whereNull('confidence')->orWhereNotIn('confidence', [Confidence::L1CoaBatch->value, Confidence::L2SupplierTds->value]))),
            default => $query->where('confidence', $level),
        };
    }

    /**
     * @param  list<string>  $allowed
     */
    private function chosen(mixed $value, array $allowed): ?string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : null;
    }
}
