<?php

namespace App\Http\Requests\Account;

use App\Http\Requests\Concerns\TranslatesValidationMessages;
use Illuminate\Foundation\Http\FormRequest;

/** The six-digit code that proves the authenticator app holds the pending secret (U-08). Whether it is right is the service's answer. */
class ConfirmTwoFactorRequest extends FormRequest
{
    use TranslatesValidationMessages;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['code' => ['required', 'string', 'max:32']];
    }
}
