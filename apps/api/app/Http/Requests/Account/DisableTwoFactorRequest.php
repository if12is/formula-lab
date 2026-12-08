<?php

namespace App\Http\Requests\Account;

use App\Http\Requests\Concerns\TranslatesValidationMessages;
use Illuminate\Foundation\Http\FormRequest;

/** Turning the second factor off: the account's password, or a current code (U-08). */
class DisableTwoFactorRequest extends FormRequest
{
    use TranslatesValidationMessages;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'password' => ['nullable', 'string', 'max:1000', 'required_without:code'],
            'code' => ['nullable', 'string', 'max:32', 'required_without:password'],
        ];
    }
}
