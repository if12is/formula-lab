<?php

namespace App\Actions\Users;

use App\Enums\UserEventType;
use App\Models\User;
use App\Models\UserAccessEvent;

/** Writes one row of the append-only account trail (U-01). `before` and `after` hold the changed facts only, never a password or its hash. */
final class RecordUserAccessEventAction
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function __invoke(User $subject, UserEventType $event, ?User $actor = null, ?array $before = null, ?array $after = null, ?string $reason = null, ?string $ip = null): UserAccessEvent
    {
        return UserAccessEvent::query()->create([
            'user_id' => $subject->getKey(),
            'actor_id' => $actor?->getKey(),
            'event' => $event,
            'before' => $before,
            'after' => $after,
            'reason' => $reason,
            'ip_address' => $ip,
            'occurred_at' => now(),
        ]);
    }
}
