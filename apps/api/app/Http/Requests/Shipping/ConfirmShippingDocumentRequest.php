<?php

namespace App\Http\Requests\Shipping;

use App\Enums\Confidence;
use App\Enums\Landed\AllocationBasis;
use App\Enums\Landed\ChargeType;
use App\Http\Requests\Concerns\TranslatesValidationMessages;
use App\Models\ShippingDocumentExtraction;
use App\Models\TradeMaterial;
use App\Support\Currencies;
use App\Support\DecimalCompare;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The human decision on a shipping-document reading: the shipment header, and for every material line and every charge of the draft, accept (with
 * the figures the person confirms or types) or reject. Accepted rows are checked like the shipment forms check them (G-07). The confidence of the
 * figures and each charge's allocation basis are chosen here: the document states neither.
 */
class ConfirmShippingDocumentRequest extends FormRequest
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
            'reference' => ['required', 'string', 'max:100'],
            'supplier_name' => ['nullable', 'string', 'max:'.config('formula.max_text_length')],
            'supplier_ref' => ['nullable', 'string', 'max:100'],
            'shipment_date' => ['required', 'date_format:Y-m-d'],
            'currency' => ['required', Rule::in(Currencies::codes())],
            'confidence' => ['required', Rule::enum(Confidence::class)],
            'lines' => ['required', 'array', 'min:1', 'max:'.(int) config('shipping_documents.max_lines')],
            'lines.*.index' => ['required', 'integer', 'min:1'],
            'lines.*.decision' => ['required', Rule::in(['accept', 'reject'])],
            'lines.*.trade_material_id' => ['nullable', 'uuid'],
            'lines.*.quantity' => ['nullable', 'string', 'regex:'.self::DECIMAL],
            'lines.*.unit' => ['nullable', Rule::in(['kg', 'g', 'mg'])],
            'lines.*.unit_price' => ['nullable', 'string', 'regex:'.self::DECIMAL],
            'lines.*.packages' => ['nullable', 'string', 'regex:'.self::DECIMAL],
            'charges' => ['present', 'array', 'max:'.(int) config('shipping_documents.max_charges')],
            'charges.*.index' => ['required', 'integer', 'min:1'],
            'charges.*.decision' => ['required', Rule::in(['accept', 'reject'])],
            'charges.*.type' => ['nullable', Rule::enum(ChargeType::class)],
            'charges.*.amount' => ['nullable', 'string', 'regex:'.self::DECIMAL],
            'charges.*.currency' => ['nullable', Rule::in(Currencies::codes())],
            'charges.*.allocation_basis' => ['nullable', Rule::enum(AllocationBasis::class)],
            'charges.*.vat_base' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $extraction = $this->route('extraction');
            if (! $extraction instanceof ShippingDocumentExtraction || $validator->errors()->hasAny(['lines', 'charges'])) {
                return;
            }

            $draft = (array) $extraction->draft;
            foreach (['lines', 'charges'] as $kind) {
                // Every row of the draft is decided, once; a row that is not of the draft is refused.
                $sent = array_column((array) $this->input($kind, []), 'index');
                sort($sent);
                if ($sent !== range(1, count((array) ($draft[$kind] ?? []))) && ! ($sent === [] && ((array) ($draft[$kind] ?? [])) === [])) {
                    $validator->errors()->add($kind, __('ship_docs.validation.every_row_decided'));

                    return;
                }
            }

            foreach ((array) $this->input('lines', []) as $index => $line) {
                if (($line['decision'] ?? null) === 'accept') {
                    $this->checkLine($validator, $index, $line);
                }
            }
            foreach ((array) $this->input('charges', []) as $index => $charge) {
                if (($charge['decision'] ?? null) === 'accept') {
                    $this->checkCharge($validator, $index, $charge);
                }
            }
        });
    }

    /** @param  array<string, mixed>  $line */
    private function checkLine(Validator $validator, int|string $index, array $line): void
    {
        foreach (['trade_material_id', 'quantity', 'unit', 'unit_price'] as $required) {
            if (blank($line[$required] ?? null)) {
                $validator->errors()->add("lines.{$index}.{$required}", __('ship_docs.validation.required_when_accepted'));
            }
        }
        if (filled($line['trade_material_id'] ?? null) && ! TradeMaterial::query()->whereKey($line['trade_material_id'])->exists()) {
            $validator->errors()->add("lines.{$index}.trade_material_id", __('ship_docs.validation.material_unknown'));
        }
        foreach (['quantity', 'packages'] as $positive) {
            if (filled($line[$positive] ?? null) && ! $validator->errors()->has("lines.{$index}.{$positive}") && DecimalCompare::compare((string) $line[$positive], '0') <= 0) {
                $validator->errors()->add("lines.{$index}.{$positive}", __('ship_docs.validation.positive'));
            }
        }
    }

    /** @param  array<string, mixed>  $charge */
    private function checkCharge(Validator $validator, int|string $index, array $charge): void
    {
        foreach (['type', 'amount', 'currency', 'allocation_basis'] as $required) {
            if (blank($charge[$required] ?? null)) {
                $validator->errors()->add("charges.{$index}.{$required}", __('ship_docs.validation.required_when_accepted'));
            }
        }
    }

    /**
     * @return array{reference: string, supplier_name: string|null, supplier_ref: string|null, shipment_date: string, currency: string, confidence: string}
     */
    public function shipmentHeader(): array
    {
        return $this->safe()->only(['reference', 'supplier_name', 'supplier_ref', 'shipment_date', 'currency', 'confidence']) + ['supplier_name' => null, 'supplier_ref' => null];
    }

    /** @return list<array<string, mixed>> */
    public function shipmentLines(): array
    {
        return array_values((array) $this->validated('lines'));
    }

    /** @return list<array<string, mixed>> */
    public function shipmentCharges(): array
    {
        return array_values((array) $this->validated('charges'));
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [...(array) __('validation.attributes'), ...(array) __('ship_docs.attributes'), ...(array) __('landed.attributes')];
    }
}
