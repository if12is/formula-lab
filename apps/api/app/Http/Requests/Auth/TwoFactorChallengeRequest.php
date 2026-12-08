<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\TranslatesValidationMessages;
use Illuminate\Foundation\Http\FormRequest;

/** The code of the second sign-in step: six digits from the authenticator app, or a recovery code (U-08). */
class TwoFactorChallengeRequest extends FormRequest
{
    use TranslatesValidationMessages;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['code' => ['required', 'string', 'max:64']];
    }
}
