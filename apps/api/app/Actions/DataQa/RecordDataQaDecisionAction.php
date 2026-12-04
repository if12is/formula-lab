<?php

namespace App\Actions\DataQa;

use App\Enums\DataQa\DataQaDecisionKind;
use App\Models\DataQaDecision;
use App\Models\DataQaFinding;

/** Writes one person's decision on a finding: who, when, why, the finding as it was and what was applied. The row is never changed afterwards. */
final class RecordDataQaDecisionAction
{
    /** @param  array<string, mixed>|null  $applied  What the fix changed, or null when nothing was changed. */
    public function __invoke(DataQaFinding $finding, DataQaDecisionKind $decision, string $reason, ?int $userId, ?array $applied): DataQaDecision
    {
        return DataQaDecision::query()->create([
            'fingerprint' => $finding->fingerprint,
            'trade_material_id' => $finding->trade_material_id,
            'check' => $finding->check,
            'decision' => $decision,
            'user_id' => $userId,
            'occurred_at' => now(),
            'reason' => $reason,
            'snapshot' => ['severity' => $finding->severity, 'property' => $finding->property, 'facts' => $finding->facts, 'refs' => $finding->refs, 'fix' => $finding->fix],
            'applied' => $applied,
        ]);
    }
}
