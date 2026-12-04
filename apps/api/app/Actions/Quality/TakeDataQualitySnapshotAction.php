<?php

namespace App\Actions\Quality;

use App\Models\DataQualityRun;
use App\Models\DataQualityUse;
use App\Support\DTOs\ValueUse;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Writes one data-quality snapshot (X-01): the run with the engine's report and every value use it was counted from, together or not at all. */
final class TakeDataQualitySnapshotAction
{
    /** Rows per insert statement. */
    private const CHUNK = 500;

    /**
     * @param  list<ValueUse>  $uses
     * @param  array<string, mixed>  $report  The engine's report of the counted uses.
     */
    public function __invoke(string $tenantId, CarbonImmutable $takenAt, ?int $takenBy, array $uses, array $report, int $formulasCount): DataQualityRun
    {
        return DB::transaction(function () use ($tenantId, $takenAt, $takenBy, $uses, $report, $formulasCount): DataQualityRun {
            $run = DataQualityRun::query()->create([
                'tenant_id' => $tenantId,
                'taken_at' => $takenAt,
                'taken_by' => $takenBy,
                'engine_version' => $report['engineVersion'],
                'input_hash' => $report['inputHash'],
                'uses_count' => count($uses),
                'formulas_count' => $formulasCount,
                'report' => $report,
            ]);
            foreach (array_chunk($uses, self::CHUNK) as $chunk) {
                DataQualityUse::query()->insert(array_map(fn (ValueUse $use): array => [...$use->toArray(), 'id' => (string) Str::uuid(), 'run_id' => $run->getKey()], $chunk));
            }

            return $run;
        });
    }
}
