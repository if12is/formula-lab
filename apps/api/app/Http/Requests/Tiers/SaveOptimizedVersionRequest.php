<?php

namespace App\Http\Requests\Tiers;

use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * Saving the optimizer's answer as a draft version (J-09): only the inputs of the solve (product, tier, balancing material); the numbers are recomputed
 * on the server. An answer that came from the assistant (P-07) also carries the target price the person asked for and the commercial inputs of the
 * reverse pricing, so the saved draft is the one that was shown.
 */
class SaveOptimizedVersionRequest extends SolveTierRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...Arr::only(parent::rules(), ['formula_id', 'tier', 'qs_material_id', 'price_basis', 'reverse', 'reverse.margin_basis', 'reverse.factory_margin_pct', 'reverse.distribution_cost_per_unit', 'reverse.wholesaler_margin_pct', 'reverse.retailer_margin_pct', 'reverse.non_formula_cost_per_unit', 'reverse.pack_fill_kg']),
            'target_per' => ['nullable', 'required_with:target_value', Rule::in(['kg', 'pack'])],
            'target_value' => ['nullable', 'required_with:target_per', 'string', 'regex:/^\d+(\.\d+)?$/'],
        ];
    }
}
