<?php

namespace App\Http\Requests\Sync;

use App\Http\Middleware\AuthenticateSyncLicence;
use App\Http\Requests\Concerns\TranslatesValidationMessages;
use App\Support\Sync\SyncActor;
use Illuminate\Foundation\Http\FormRequest;

/** `GET /api/sync/pull?since=<change sequence>`: 0 returns everything the tenant may see. */
class PullSyncChangesRequest extends FormRequest
{
    use TranslatesValidationMessages;

    public function authorize(): bool
    {
        return $this->actor() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['since' => ['required', 'integer', 'min:0']];
    }

    public function actor(): ?SyncActor
    {
        $actor = $this->attributes->get(AuthenticateSyncLicence::ATTRIBUTE);

        return $actor instanceof SyncActor ? $actor : null;
    }
}
