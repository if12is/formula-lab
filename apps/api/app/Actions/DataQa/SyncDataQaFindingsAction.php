<?php

namespace App\Actions\DataQa;

use App\Models\DataQaFinding;
use App\Models\TradeMaterial;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Writes the engine's latest detection for the scanned materials: a finding already known (same fingerprint) is stamped seen again, a new one
 * is added, and one the data no longer shows is stamped resolved. Findings of other materials are left alone.
 */
final class SyncDataQaFindingsAction
{
    /**
     * @param  list<array<string, mixed>>  $findings  The engine's findings for `$materials`.
     * @param  Collection<int, TradeMaterial>  $materials  The materials that were checked.
     * @return array{detected: int, new: int, resolved: int}
     */
    public function __invoke(array $findings, Collection $materials): array
    {
        return DB::transaction(function () use ($findings, $materials): array {
            $now = now();
            $byId = $materials->keyBy(fn (TradeMaterial $material): string => $material->getKey());
            $existing = DataQaFinding::query()->whereIn('fingerprint', array_column($findings, 'fingerprint'))->get()->keyBy('fingerprint');
            $new = 0;

            foreach ($findings as $finding) {
                $row = $existing->get($finding['fingerprint']);
                if ($row !== null) {
                    $row->update(['last_seen_at' => $now, 'resolved_at' => null]);

                    continue;
                }
                DataQaFinding::query()->create([
                    'tenant_id' => $byId[$finding['materialId']]->tenant_id,
                    'trade_material_id' => $finding['materialId'],
                    'check' => $finding['check'],
                    'severity' => $finding['severity'],
                    'property' => $finding['property'],
                    'fingerprint' => $finding['fingerprint'],
                    'facts' => $finding['facts'],
                    'refs' => $finding['refs'],
                    'fix' => $finding['fix'],
                    'first_seen_at' => $now,
                    'last_seen_at' => $now,
                ]);
                $new++;
            }

            $resolved = DataQaFinding::query()
                ->whereIn('trade_material_id', $byId->keys()->all())
                ->whereNull('resolved_at')
                ->whereNotIn('fingerprint', array_column($findings, 'fingerprint'))
                ->update(['resolved_at' => $now]);

            return ['detected' => count($findings), 'new' => $new, 'resolved' => $resolved];
        });
    }
}
