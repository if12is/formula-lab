<?php

namespace App\Actions\Account;

use App\Models\User;
use App\Support\Auth\DeviceLabel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The browser sessions the account holds (the `sessions` table of the database session driver), newest activity first, the current one marked. */
final class ListUserSessionsAction
{
    /** @return list<array{id: string, current: bool, browser: ?string, system: ?string, ip: ?string, last_active_at: string}> */
    public function __invoke(User $user, string $currentSessionId): array
    {
        return DB::table('sessions')
            ->where('user_id', $user->getKey())
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(function (object $row) use ($currentSessionId): array {
                $device = DeviceLabel::parse($row->user_agent);

                return [
                    'id' => (string) $row->id,
                    'current' => (string) $row->id === $currentSessionId,
                    'browser' => $device['browser'],
                    'system' => $device['system'],
                    'ip' => $row->ip_address,
                    'last_active_at' => Carbon::createFromTimestamp((int) $row->last_activity)->toIso8601String(),
                ];
            })
            ->values()
            ->all();
    }
}
