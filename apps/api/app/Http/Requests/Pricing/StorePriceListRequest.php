<?php

namespace App\Http\Requests\Pricing;

use App\Http\Requests\Concerns\TranslatesValidationMessages;
use App\Models\PriceList;
use App\Rules\TenantUnique;
use Illuminate\Foundation\Http\FormRequest;

/** A new price list: its name (unique inside the tenant). It starts active, empty and unpublished. */
class StorePriceListRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255', new TenantUnique(PriceList::class, 'name')],
        ];
    }
}
