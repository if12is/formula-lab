<?php

namespace App\Http\Requests\Landed;

use App\Enums\Confidence;
use App\Enums\Landed\AllocationBasis;
use App\Enums\Landed\ChargeMode;
use App\Enums\Landed\ChargeType;
use App\Http\Requests\Concerns\TranslatesValidationMessages;
use App\Models\Source;
use App\Rules\TenantExists;
use App\Support\Currencies;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A charge of a shipment (G-07), for adding and editing: its type, its amount and currency, the basis it is allocated over the lines by
 * (chosen per charge) and whether VAT is charged on it too. A duty may instead be worked from each line's own duty rate (no amount). An
 * amount with more places than the allocation precision is refused, never rounded.
 */
class StoreShipmentChargeRequest extends FormRequest
{
    use TranslatesValidationMessages;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $places = (int) config('landed.allocation_places');
        $fromRates = $this->input('mode') === ChargeMode::LineRates->value;

        return [
            'type' => ['required', Rule::enum(ChargeType::class)],
            'mode' => ['required', Rule::enum(ChargeMode::class)],
            'amount' => $fromRates ? ['nullable'] : ['required', 'string', 'regex:/^\d{1,12}'.($places > 0 ? "(\\.\\d{1,{$places}})?" : '').'$/'],
            'currency' => $fromRates ? ['nullable'] : ['required', Rule::in(Currencies::codes())],
            'allocation_basis' => ['required', Rule::enum(AllocationBasis::class)],
            'vat_base' => ['required', 'boolean'],
            'source_id' => ['nullable', 'uuid', new TenantExists(Source::class, 'id')],
            'confidence' => ['required', Rule::enum(Confidence::class)],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->input('mode') === ChargeMode::LineRates->value && $this->input('type') !== ChargeType::Duty->value) {
                $validator->errors()->add('mode', __('landed.errors.line_rates_only_duty'));
            }
        });
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [...(array) __('validation.attributes'), ...(array) __('landed.attributes')];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [...parent::messages(), 'amount.regex' => __('landed.errors.amount_places', ['places' => config('landed.allocation_places')])];
    }

    /**
     * What is saved: a duty from the lines' rates has no amount and is counted in EGP.
     *
     * @return array<string, mixed>
     */
    public function chargeData(): array
    {
        $data = $this->validated();
        $fromRates = $data['mode'] === ChargeMode::LineRates->value;

        return [
            'type' => $data['type'],
            'mode' => $data['mode'],
            'amount' => $fromRates ? null : $data['amount'],
            'currency' => $fromRates ? Currencies::base() : $data['currency'],
            'allocation_basis' => $data['allocation_basis'],
            'vat_base' => (bool) $data['vat_base'],
            'source_id' => $data['source_id'] ?? null,
            'confidence' => $data['confidence'],
            'note' => $data['note'] ?? null,
        ];
    }
}
