<?php

namespace App\Http\Requests\Sync;

use App\Http\Middleware\AuthenticateSyncLicence;
use App\Http\Requests\Concerns\TranslatesValidationMessages;
use App\Support\Sync\SyncActor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/** A push batch (plan/02-specs/desktop-offline.md, "Sync contract"). The shape is checked here; whether each entry may be applied is decided per entry by the service. */
class PushSyncBatchRequest extends FormRequest
{
    use TranslatesValidationMessages;

    /** The licence decides who the caller is; the body must say the same, so a device cannot push into another tenant by naming it. */
    public function authorize(): bool
    {
        $actor = $this->actor();

        return $actor !== null && $this->input('tenant_id') === $actor->tenantId && $this->input('device_id') === $actor->deviceId;
    }

    protected function failedAuthorization(): void
    {
        throw new HttpResponseException(response()->json(['message' => __('sync.errors.tenant_mismatch')], 403));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'device_id' => ['required', 'string', 'max:64'],
            'tenant_id' => ['required', 'uuid'],
            'batch_key' => ['nullable', 'string', 'size:64'],
            'items' => ['required', 'array', 'min:1', 'max:'.(int) config('sync.max_batch_items')],
            'items.*.idempotency_key' => ['required', 'string', 'size:64'],
            'items.*.table' => ['required', 'string', 'max:40'],
            'items.*.record_id' => ['required', 'uuid'],
            'items.*.op' => ['required', Rule::in(['upsert', 'delete'])],
            'items.*.payload' => ['present', 'nullable', 'array'],
            'items.*.base_version' => ['present', 'nullable', 'string', 'size:64'],
        ];
    }

    public function actor(): ?SyncActor
    {
        $actor = $this->attributes->get(AuthenticateSyncLicence::ATTRIBUTE);

        return $actor instanceof SyncActor ? $actor : null;
    }
}
