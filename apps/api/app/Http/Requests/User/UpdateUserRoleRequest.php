<?php

namespace App\Http\Requests\User;

use App\Enums\Role;
use App\Http\Requests\Concerns\TranslatesValidationMessages;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The new role of an account and, optionally, why (kept in the access trail). */
class UpdateUserRoleRequest extends FormRequest
{
    use TranslatesValidationMessages;

    public function authorize(): bool
    {
        return $this->user()?->can('users.manage') === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'role' => ['required', Rule::enum(Role::class)],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function role(): Role
    {
        return Role::from($this->validated('role'));
    }
}
