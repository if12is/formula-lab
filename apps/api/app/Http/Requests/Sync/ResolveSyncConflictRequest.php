<?php

namespace App\Http\Requests\Sync;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Enums\Sync\SyncResolution;
use App\Http\Requests\Concerns\TranslatesValidationMessages;
use App\Models\SyncConflict;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A person's decision on a sync conflict: the decision, the reason (required, so the record says why), and for a merge the columns written by hand. */
class ResolveSyncConflictRequest extends FormRequest
{
    use TranslatesValidationMessages;

    /** Until accounts exist (U-01) the screen belongs to the install's own tenant: a conflict of another tenant is not decidable here. */
    public function authorize(): bool
    {
        $conflict = $this->route('conflict');

        return $conflict instanceof SyncConflict && $conflict->tenant_id === app(EnsureDefaultTenantAction::class)()->getKey();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
            'decision' => ['required', Rule::enum(SyncResolution::class)],
            'reason' => ['required', 'string', 'max:'.(int) config('sync.max_reason_length')],
            'merge' => ['nullable', 'array'],
        ];

        foreach ($this->mergeableColumns() as $column) {
            $rules["merge.{$column}"] = [Rule::requiredIf(fn (): bool => $this->input('decision') === SyncResolution::Merge->value && $column !== 'tier' && $column !== 'fx_rate' && $column !== 'fx_source'), 'nullable', 'string', 'max:255'];
        }

        return $rules;
    }

    /** The merged columns, or null when the decision is not a merge. @return array<string, string|null>|null */
    public function mergeFields(): ?array
    {
        if ($this->validated('decision') !== SyncResolution::Merge->value) {
            return null;
        }

        return array_intersect_key((array) $this->validated('merge'), array_flip($this->mergeableColumns()));
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        $attributes = [...(array) __('validation.attributes'), 'decision' => __('sync.attributes.decision'), 'reason' => __('sync.attributes.reason'), 'merge' => __('sync.attributes.merge')];
        foreach ($this->mergeableColumns() as $column) {
            $attributes["merge.{$column}"] = __("sync.attributes.merge_{$column}");
        }

        return $attributes;
    }

    /** @return list<string> */
    private function mergeableColumns(): array
    {
        $conflict = $this->route('conflict');
        $root = $conflict instanceof SyncConflict ? collect($conflict->local_state['entries'])->first(fn (array $entry): bool => $entry['key'] === $conflict->local_state['root']) : null;

        return $root === null ? [] : (array) config("sync.mergeable_columns.{$root['table']}", []);
    }
}
