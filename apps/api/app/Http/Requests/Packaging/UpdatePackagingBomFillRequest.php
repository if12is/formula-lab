<?php

namespace App\Http\Requests\Packaging;

use App\Enums\Confidence;
use App\Http\Requests\Concerns\TranslatesValidationMessages;
use App\Models\Source;
use App\Rules\TenantExists;
use App\Support\DecimalCompare;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The fill spec of a packaging BOM (H-06 / H-07): nominal volume (mL), overfill %, headspace % and the MEASURED product density (g/mL)
 * with its source and confidence. Every figure may be left empty (the fill card then names the gap, never a zero); there is no default
 * overfill and no minimum fill rule here (the ES 2295 minimum is N-11). A density needs the source and confidence of its measurement.
 */
class UpdatePackagingBomFillRequest extends FormRequest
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
            'fill_nominal_ml' => ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,4})?$/'],
            'fill_overfill_pct' => ['nullable', 'string', 'regex:/^\d{1,3}(\.\d{1,6})?$/'],
            'fill_headspace_pct' => ['nullable', 'string', 'regex:/^\d{1,3}(\.\d{1,6})?$/'],
            'product_density_g_ml' => ['nullable', 'string', 'regex:/^\d{1,3}(\.\d{1,6})?$/'],
            'density_source_id' => ['nullable', 'uuid', new TenantExists(Source::class, 'id')],
            'density_confidence' => ['nullable', Rule::enum(Confidence::class)],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $positive = fn (string $field): bool => $this->filled($field) && ! $validator->errors()->has($field) && DecimalCompare::compare((string) $this->input($field), '0') <= 0;

            foreach (['fill_nominal_ml', 'product_density_g_ml'] as $field) {
                if ($positive($field)) {
                    $validator->errors()->add($field, __('packaging.errors.positive'));
                }
            }

            if ($this->filled('fill_headspace_pct') && ! $validator->errors()->has('fill_headspace_pct') && DecimalCompare::compare((string) $this->input('fill_headspace_pct'), '100') > 0) {
                $validator->errors()->add('fill_headspace_pct', __('packaging.bom.errors.headspace_max_100'));
            }

            if ($this->filled('product_density_g_ml')) {
                foreach (['density_source_id', 'density_confidence'] as $field) {
                    if (! $this->filled($field)) {
                        $validator->errors()->add($field, __('packaging.bom.errors.source_required'));
                    }
                }
            }
        });
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [...(array) __('validation.attributes'), ...(array) __('packaging.bom.attributes')];
    }

    /**
     * What is saved: an empty figure becomes null ("not recorded"); a source without a density to vouch for is not kept (the table ties them).
     *
     * @return array<string, mixed>
     */
    public function fillData(): array
    {
        $data = $this->validated();
        $hasDensity = ($data['product_density_g_ml'] ?? null) !== null;

        return [
            'fill_nominal_ml' => $data['fill_nominal_ml'] ?? null,
            'fill_overfill_pct' => $data['fill_overfill_pct'] ?? null,
            'fill_headspace_pct' => $data['fill_headspace_pct'] ?? null,
            'product_density_g_ml' => $data['product_density_g_ml'] ?? null,
            'density_source_id' => $hasDensity ? ($data['density_source_id'] ?? null) : null,
            'density_confidence' => $hasDensity ? ($data['density_confidence'] ?? null) : null,
        ];
    }
}
