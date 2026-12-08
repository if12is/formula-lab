<?php

namespace App\Http\Requests\Account;

use App\Http\Requests\Concerns\TranslatesValidationMessages;
use Illuminate\Foundation\Http\FormRequest;

/** New recovery codes replace the old ones, so the account's password is asked again (U-08). */
class RegenerateRecoveryCodesRequest extends FormRequest
{
    use TranslatesValidationMessages;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['password' => ['required', 'string', 'max:1000']];
    }
}
