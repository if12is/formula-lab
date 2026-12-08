<?php

namespace App\Http\Requests\Landed;

use App\Enums\Confidence;
use App\Enums\TaxMode;
use App\Http\Requests\Concerns\TranslatesValidationMessages;
use App\Models\Shipment;
use App\Models\Source;
use App\Rules\TenantExists;
use App\Services\Tax\TaxRegimeService;
use App\Support\Currencies;
use App\Support\DecimalCompare;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The header of a shipment (G-07), for adding and editing: its reference, supplier as text, the document the invoice figures come from, the
 * date, the invoice currency and where its dated exchange rate comes from, and the input VAT choice (G-08). A rate typed on the shipment is
 * a sourced figure: it needs its date (not after the shipment), source and confidence.
 */
class StoreShipmentRequest extends FormRequest
{
    use TranslatesValidationMessages;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $manual = $this->usesManualRate();

        return [
            'reference' => ['required', 'string', 'max:100'],
            'supplier_name' => ['nullable', 'string', 'max:'.config('formula.max_text_length')],
            'supplier_ref' => ['nullable', 'string', 'max:100'],
            'sanad_purchase_uuid' => ['nullable', 'uuid'],
            'shipment_date' => ['required', 'date_format:Y-m-d'],
            'currency' => ['required', Rule::in(Currencies::codes())],
            'fx_mode' => ['nullable', Rule::in([Shipment::FX_TABLE, Shipment::FX_MANUAL])],
            'fx_rate' => $manual ? ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,8})?$/'] : ['nullable'],
            'fx_rate_date' => $manual ? ['required', 'date_format:Y-m-d'] : ['nullable'],
            'fx_source_id' => $manual ? ['required', 'uuid', new TenantExists(Source::class, 'id')] : ['nullable'],
            'fx_confidence' => $manual ? ['required', Rule::enum(Confidence::class)] : ['nullable'],
            'source_id' => ['required', 'uuid', new TenantExists(Source::class, 'id')],
            'vat_setting' => ['nullable', 'string', Rule::in(app(TaxRegimeService::class)->settingValues())],
            'vat_recoverable' => ['nullable', Rule::in(['1', '0'])],
            'note' => ['nullable', 'string', 'max:'.config('lab.max_note_length')],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->usesManualRate() || $validator->errors()->hasAny(['fx_rate', 'fx_rate_date', 'shipment_date'])) {
                return;
            }

            if (DecimalCompare::compare((string) $this->input('fx_rate'), '0') <= 0) {
                $validator->errors()->add('fx_rate', __('landed.errors.rate_positive'));
            }

            if ((string) $this->input('fx_rate_date') > (string) $this->input('shipment_date')) {
                $validator->errors()->add('fx_rate_date', __('landed.errors.rate_after_shipment'));
            }
        });
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [...(array) __('validation.attributes'), ...(array) __('landed.attributes')];
    }

    /**
     * What is saved: the rate fields only for a typed rate on a foreign currency; the VAT choice split into its mode and rate.
     *
     * @return array<string, mixed>
     */
    public function shipmentData(): array
    {
        $data = $this->validated();
        $manual = $this->usesManualRate();
        $setting = (string) ($data['vat_setting'] ?? '');
        $isRate = str_starts_with($setting, TaxRegimeService::RATE_PREFIX);

        return [
            'reference' => $data['reference'],
            'supplier_name' => $data['supplier_name'] ?? null,
            'supplier_ref' => $data['supplier_ref'] ?? null,
            'sanad_purchase_uuid' => $data['sanad_purchase_uuid'] ?? null,
            'shipment_date' => $data['shipment_date'],
            'currency' => $data['currency'],
            'fx_mode' => $manual ? Shipment::FX_MANUAL : Shipment::FX_TABLE,
            'fx_rate' => $manual ? $data['fx_rate'] : null,
            'fx_rate_date' => $manual ? $data['fx_rate_date'] : null,
            'fx_source_id' => $manual ? $data['fx_source_id'] : null,
            'fx_confidence' => $manual ? $data['fx_confidence'] : null,
            'source_id' => $data['source_id'],
            'vat_mode' => $setting === '' ? null : ($isRate ? TaxMode::Rate->value : TaxMode::Disabled->value),
            'vat_rate_pct' => $isRate ? substr($setting, strlen(TaxRegimeService::RATE_PREFIX)) : null,
            'vat_recoverable' => match ($data['vat_recoverable'] ?? null) {
                '1' => true,
                '0' => false,
                default => null,
            },
            'note' => $data['note'] ?? null,
        ];
    }

    /** A rate is typed only for a foreign currency: the base currency has none. */
    private function usesManualRate(): bool
    {
        return $this->input('fx_mode') === Shipment::FX_MANUAL && ! Currencies::isBase((string) $this->input('currency'));
    }
}
