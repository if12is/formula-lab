<?php

namespace App\Http\Controllers\User;

use App\Enums\Role;
use App\Exceptions\Domain\AccessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\User\DisableUserRequest;
use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRoleRequest;
use App\Models\User;
use App\Services\Users\UserListService;
use App\Services\Users\UserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** U-01: the Users screen of the owner: the list, a new account, a role change, disable and enable. */
class UserController extends Controller
{
    public function __construct(private UserService $users, private UserListService $listService) {}

    public function index(Request $request): InertiaResponse
    {
        return Inertia::render('Users/Index', [
            'list' => $this->listService->list($request),
            'roleOptions' => Role::options(),
            'currentUserId' => $request->user()?->getKey(),
            'passwordMinLength' => (int) config('rbac.password_min_length'),
            'urls' => ['store' => route('users.store', [], false)],
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $this->users->create($request->validated('name'), $request->validated('email'), $request->validated('password'), $request->role(), $request->user());

        return redirect()->route('users.index')->with('success', __('users.created'));
    }

    public function updateRole(UpdateUserRoleRequest $request, User $user): RedirectResponse
    {
        try {
            $this->users->changeRole($user, $request->role(), $request->user(), $request->validated('reason'));
        } catch (AccessException $exception) {
            return back()->withErrors(['role' => $exception->getMessage()]);
        }

        return back()->with('success', __('users.role_changed'));
    }

    public function disable(DisableUserRequest $request, User $user): RedirectResponse
    {
        try {
            $this->users->disable($user, $request->user(), $request->validated('reason'));
        } catch (AccessException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', __('users.disabled'));
    }

    public function enable(Request $request, User $user): RedirectResponse
    {
        $this->users->enable($user, $request->user());

        return back()->with('success', __('users.enabled'));
    }
}
