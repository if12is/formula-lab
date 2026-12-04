<?php

namespace App\Http\Requests\Compliance;

use App\Http\Requests\Concerns\TranslatesValidationMessages;
use Illuminate\Foundation\Http\FormRequest;

/** The CAS numbers a formula's materials contain: what the reference tables are asked about. */
class ReferenceRowsRequest extends FormRequest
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
            'cas' => ['required', 'array', 'min:1', 'max:'.(int) config('compliance_reference.max_cas_per_request')],
            // A CAS number as written: digits and hyphens (a test fixture may use letters); nothing that could break out of a literal.
            'cas.*' => ['required', 'string', 'max:30', 'regex:/^[0-9A-Za-z-]+$/'],
        ];
    }

    /** @return list<string> */
    public function casNumbers(): array
    {
        return array_values(array_unique(array_map('strval', (array) $this->validated('cas'))));
    }
}
