<?php

namespace Database\Factories;

use App\Enums\UserEventType;
use App\Models\User;
use App\Models\UserAccessEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<UserAccessEvent> */
class UserAccessEventFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'actor_id' => null,
            'event' => UserEventType::SignedIn,
            'before' => null,
            'after' => null,
            'reason' => null,
            'ip_address' => null,
            'occurred_at' => now(),
        ];
    }
}
