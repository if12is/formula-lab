<?php

namespace App\Http\Requests\Landed;

use App\Enums\Confidence;
use App\Http\Requests\Concerns\TranslatesValidationMessages;
use App\Models\Source;
use App\Models\TradeMaterial;
use App\Rules\TenantExists;
use App\Support\DecimalCompare;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A line of a shipment (G-07), for adding and editing: the material, the quantity (a mass unit) and the invoice price per that unit, the
 * optional volume and package count a charge may be allocated by, and the line's own customs duty rate (which then needs its source). Every
 * line states the confidence of its invoice figures; its source is the shipment's document unless it names another.
 */
class StoreShipmentLineRequest extends FormRequest
{
    use TranslatesValidationMessages;

    private const DECIMAL = '/^\d{1,12}(\.\d{1,6})?$/';

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'trade_material_id' => ['required', 'uuid', new TenantExists(TradeMaterial::class, 'id')],
            'quantity' => ['required', 'string', 'regex:'.self::DECIMAL],
            'unit' => ['required', Rule::in(['kg', 'g', 'mg'])],
            'unit_price' => ['required', 'string', 'regex:'.self::DECIMAL],
            'volume' => ['nullable', 'string', 'regex:'.self::DECIMAL],
            'volume_unit' => ['nullable', Rule::in(['L', 'mL'])],
            'packages' => ['nullable', 'string', 'regex:'.self::DECIMAL],
            'duty_rate_pct' => ['nullable', 'string', 'regex:/^\d{1,4}(\.\d{1,4})?$/'],
            'duty_source_id' => ['nullable', 'uuid', new TenantExists(Source::class, 'id')],
            'duty_confidence' => ['nullable', Rule::enum(Confidence::class)],
            'source_id' => ['nullable', 'uuid', new TenantExists(Source::class, 'id')],
            'confidence' => ['required', Rule::enum(Confidence::class)],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach (['quantity', 'volume', 'packages'] as $field) {
                if ($this->filled($field) && ! $validator->errors()->has($field) && DecimalCompare::compare((string) $this->input($field), '0') <= 0) {
                    $validator->errors()->add($field, __('landed.errors.positive'));
                }
            }

            if ($this->filled('volume') && ! $this->filled('volume_unit')) {
                $validator->errors()->add('volume_unit', __('landed.errors.volume_unit_required'));
            }

            if ($this->filled('duty_rate_pct')) {
                foreach (['duty_source_id', 'duty_confidence'] as $field) {
                    if (! $this->filled($field)) {
                        $validator->errors()->add($field, __('landed.errors.duty_source_required'));
                    }
                }
            }
        });
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [...(array) __('validation.attributes'), ...(array) __('landed.attributes')];
    }

    /**
     * What is saved: an empty optional figure becomes null so it stays "not recorded"; a duty source with no duty rate is not kept.
     *
     * @return array<string, mixed>
     */
    public function lineData(): array
    {
        $data = $this->validated();
        $hasDuty = ($data['duty_rate_pct'] ?? null) !== null;
        $hasVolume = ($data['volume'] ?? null) !== null;

        return [
            'trade_material_id' => $data['trade_material_id'],
            'quantity' => $data['quantity'],
            'unit' => $data['unit'],
            'unit_price' => $data['unit_price'],
            'volume' => $data['volume'] ?? null,
            'volume_unit' => $hasVolume ? $data['volume_unit'] : null,
            'packages' => $data['packages'] ?? null,
            'duty_rate_pct' => $data['duty_rate_pct'] ?? null,
            'duty_source_id' => $hasDuty ? $data['duty_source_id'] : null,
            'duty_confidence' => $hasDuty ? $data['duty_confidence'] : null,
            'source_id' => $data['source_id'] ?? null,
            'confidence' => $data['confidence'],
        ];
    }
}
