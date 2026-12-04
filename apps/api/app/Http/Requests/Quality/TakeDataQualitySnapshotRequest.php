<?php

namespace App\Http\Requests\Quality;

use App\Http\Requests\Concerns\TranslatesValidationMessages;
use Illuminate\Foundation\Http\FormRequest;

/** Takes a data-quality snapshot (X-01). It carries no input: the snapshot reads the app's own records. */
class TakeDataQualitySnapshotRequest extends FormRequest
{
    use TranslatesValidationMessages;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
