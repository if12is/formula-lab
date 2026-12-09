<?php

namespace App\Http\Requests\Production;

use App\Http\Requests\Concerns\TranslatesValidationMessages;
use Illuminate\Foundation\Http\FormRequest;

/** The hash read off a printed signed batch report (F-12): 64 hexadecimal characters. */
class VerifyBatchReportRequest extends FormRequest
{
    use TranslatesValidationMessages;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['hash' => ['required', 'string', 'regex:/^[0-9a-fA-F]{64}$/']];
    }

    public function hash(): string
    {
        return (string) $this->validated('hash');
    }
}
