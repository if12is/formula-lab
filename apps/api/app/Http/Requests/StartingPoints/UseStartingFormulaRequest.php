<?php

namespace App\Http\Requests\StartingPoints;

use App\Enums\ProductTier;
use App\Http\Requests\Concerns\TranslatesValidationMessages;
use App\Models\StartingFormula;
use App\Models\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Starting a draft from a suggestion: the new formula's identity and the material chosen for each role. */
class UseStartingFormulaRequest extends FormRequest
{
    use TranslatesValidationMessages;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [...(array) __('validation.attributes'), ...(array) __('starting_points.attributes')];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $tenantId = Tenant::query()->where('name', config('formula.default_tenant_name'))->value('id');
        /** @var StartingFormula $formula */
        $formula = $this->route('startingFormula');

        return [
            'code' => ['required', 'string', 'max:50', Rule::unique('formulas', 'code')->where('tenant_id', $tenantId)],
            'name' => ['required', 'string', 'max:'.config('formula.max_text_length')],
            'tier' => ['nullable', Rule::enum(ProductTier::class)],
            'map' => ['present', 'array', 'max:'.count($formula->lines)],
            'map.*' => ['nullable', 'uuid', 'exists:trade_materials,id'],
        ];
    }

    /** @return array{code: string, name: string, tier: string|null, map: array<string, string|null>} */
    public function startingData(): array
    {
        $data = $this->validated();

        return [
            'code' => $data['code'],
            'name' => $data['name'],
            'tier' => $data['tier'] ?? null,
            'map' => array_filter($data['map'] ?? [], fn (?string $id): bool => $id !== null && $id !== ''),
        ];
    }
}
