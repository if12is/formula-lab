<?php

namespace App\Http\Requests\Production;

use App\Http\Requests\Concerns\TranslatesValidationMessages;
use App\Services\Production\ProductionAudience;
use Illuminate\Foundation\Http\FormRequest;

/** Issues the signed report of a closed batch (F-12). The report carries the recipe and its cost, so only a role that sees both may ask; a flagged draft is an explicit choice. */
class IssueBatchReportRequest extends FormRequest
{
    use TranslatesValidationMessages;

    public function authorize(): bool
    {
        $audience = app(ProductionAudience::class);

        return $audience->seesPrices($this->user()) && $audience->seesPercentages($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['allow_draft' => ['sometimes', 'boolean']];
    }

    public function allowsDraft(): bool
    {
        return $this->boolean('allow_draft');
    }
}
