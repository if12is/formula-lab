<?php

namespace App\Http\Requests\DataQa;

use App\Http\Requests\Concerns\TranslatesValidationMessages;
use Illuminate\Foundation\Http\FormRequest;

/** Accepting or rejecting a data-quality finding: the reason is required, so the record says why the data was (or was not) changed. */
class DecideDataQaFindingRequest extends FormRequest
{
    use TranslatesValidationMessages;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:'.(int) config('data_qa.max_reason_length')]];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [...(array) __('validation.attributes'), ...(array) __('data_qa.attributes')];
    }
}
