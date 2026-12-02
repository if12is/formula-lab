<?php

namespace App\Http\Requests\Production;

use App\Http\Requests\Concerns\TranslatesValidationMessages;
use App\Services\Production\ProductionAudience;
use Illuminate\Foundation\Http\FormRequest;

/** Records the actual cost of a closed batch (Q-06). It carries no input: the engine reads the batch, and only a role that sees costs may ask. */
class RecordBatchActualCostRequest extends FormRequest
{
    use TranslatesValidationMessages;

    public function authorize(): bool
    {
        return app(ProductionAudience::class)->seesPrices($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
