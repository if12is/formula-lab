<?php

namespace App\Http\Requests\User;

use App\Enums\Role;
use App\Http\Requests\Concerns\TranslatesValidationMessages;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** A new account: name, e-mail, role and the first password (the owner hands it over; the person can have it changed with the server command). */
class StoreUserRequest extends FormRequest
{
    use TranslatesValidationMessages;

    public function authorize(): bool
    {
        return $this->user()?->can('users.manage') === true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'role' => ['required', Rule::enum(Role::class)],
            'password' => ['required', 'string', 'confirmed', Password::min((int) config('rbac.password_min_length'))],
        ];
    }

    public function role(): Role
    {
        return Role::from($this->validated('role'));
    }
}
