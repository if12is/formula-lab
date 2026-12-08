<?php

namespace App\Actions\ReferenceData;

use App\Enums\ReferenceData\ReferenceWatchOutcome;
use App\Exceptions\Domain\ReferenceWatchException;
use App\Models\ReferenceWatchAcknowledgement;
use App\Models\ReferenceWatchCheck;

/** X-02 / X-03: a person records that they read a flagged change. It changes no reference table: applying an amendment stays a deliberate import. */
final class AcknowledgeReferenceWatchChangeAction
{
    /** @throws ReferenceWatchException When the look is not a change, or the change was already acknowledged. */
    public function __invoke(ReferenceWatchCheck $check, ?int $userId, ?string $note): ReferenceWatchAcknowledgement
    {
        if ($check->outcome !== ReferenceWatchOutcome::Changed) {
            throw ReferenceWatchException::notAChange();
        }
        if ($check->acknowledgement()->exists()) {
            throw ReferenceWatchException::alreadyAcknowledged();
        }

        return ReferenceWatchAcknowledgement::query()->create([
            'reference_watch_check_id' => $check->getKey(),
            'user_id' => $userId,
            'acknowledged_at' => now(),
            'note' => $note === null || trim($note) === '' ? null : trim($note),
        ]);
    }
}
