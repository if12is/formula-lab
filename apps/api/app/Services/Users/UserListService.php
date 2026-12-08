<?php

namespace App\Services\Users;

use App\Enums\Role;
use App\Http\Filters\ListQuery;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Read side of the Users screen (U-01): search, role and status filters, last sign-in range, sort, paging. */
final class UserListService
{
    /**
     * The whole `list` prop for /users.
     *
     * @return array<string, mixed>
     */
    public function list(Request $request): array
    {
        return ListQuery::for(User::query()->where('tenant_id', app(CurrentTenant::class)->id()), $request)
            ->search(['name', 'email'], 'users.search_placeholder')
            ->select('role', Role::class, labelKey: 'users.filters.role')
            ->select('status', [
                ['value' => 'active', 'labelKey' => 'users.status.active'],
                ['value' => 'disabled', 'labelKey' => 'users.status.disabled'],
            ], labelKey: 'users.filters.status', using: fn (Builder $query, string $value) => $value === 'disabled' ? $query->whereNotNull('disabled_at') : $query->whereNull('disabled_at'))
            ->dateRange('last_login_at', labelKey: 'users.filters.last_login_at')
            ->sortable(['name', 'email', 'role', 'last_login_at', 'created_at'], default: 'name', labelPrefix: 'users.sorts')
            ->perPage(25, [10, 25, 50, 100])
            ->paginate(fn (User $user): array => [
                'id' => $user->getKey(),
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->roleEnum()?->value,
                'disabled' => $user->isDisabled(),
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'created_at' => $user->created_at?->toIso8601String(),
            ]);
    }
}
