<?php

namespace App\Http\Requests\Landed;

use App\Http\Requests\Concerns\TranslatesValidationMessages;
use Illuminate\Foundation\Http\FormRequest;

/** A person tying a certificate of analysis to an intake line: the certificate and the reason (required, so the record says why). */
class LinkPurchaseLineCoaRequest extends FormRequest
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
            'coa_extraction_id' => ['required', 'uuid', 'exists:coa_extractions,id'],
            'reason' => ['required', 'string', 'max:1000', 'regex:/\S/u'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [...(array) __('validation.attributes'), ...(array) __('landed.attributes')];
    }
}
