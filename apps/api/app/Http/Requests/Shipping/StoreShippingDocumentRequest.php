<?php

namespace App\Http\Requests\Shipping;

use App\Http\Requests\Concerns\TranslatesValidationMessages;
use Illuminate\Foundation\Http\FormRequest;

/** A supplier invoice or bill of lading to read: the file (type and size limits from config shipping_documents.file). */
class StoreShippingDocumentRequest extends FormRequest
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
            'file' => ['required', 'file', 'mimes:'.implode(',', (array) config('shipping_documents.file.mimes')), 'max:'.(int) config('shipping_documents.file.max_kb')],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [...(array) __('validation.attributes'), ...(array) __('ship_docs.attributes')];
    }
}
