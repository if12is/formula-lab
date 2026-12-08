<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\TranslatesValidationMessages;
use Illuminate\Foundation\Http\FormRequest;

/** E-mail and password of the sign-in form. Whether the pair is right is SignInService's answer; this only checks the shape. */
class LoginRequest extends FormRequest
{
    use TranslatesValidationMessages;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:1000'],
            'remember' => ['nullable', 'boolean'],
        ];
    }
}
