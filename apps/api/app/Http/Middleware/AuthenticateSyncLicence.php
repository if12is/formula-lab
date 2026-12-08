<?php

namespace App\Http\Middleware;

use App\Enums\License\LicenseStatus;
use App\Exceptions\Domain\SyncException;
use App\Models\Tenant;
use App\Services\License\PlanCatalog;
use App\Support\Clock\Clock;
use App\Support\License\LicenseVerifier;
use App\Support\Sync\SyncActor;
use App\Support\Tenancy\CurrentTenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * V-07: authenticates /api/sync/* with the signed licence the desktop already holds (U-09): no new auth system. The licence travels as
 * `Authorization: Licence <base64 of the .lic file>` and is verified with the same verifier the screens use (signature, plan, dates, tenant,
 * device). Its `tenant_id` claim names the tenant (stable id; a name-only licence from before CL-2 is matched by tenant name, deprecated); the device is the `X-Device-Id` header, which a
 * device-bound licence must match. The result is the `sync_actor` request attribute. It knows a device and a tenant, not a person (U-01).
 */
class AuthenticateSyncLicence
{
    public const ATTRIBUTE = 'sync_actor';

    public function __construct(private readonly LicenseVerifier $verifier, private readonly PlanCatalog $catalog, private readonly Clock $clock) {}

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $actor = $this->actor($request);
            $request->attributes->set(self::ATTRIBUTE, $actor);
        } catch (SyncException $exception) {
            return response()->json(['message' => $exception->getMessage()], $exception->status);
        }

        // U-04: no account is signed in on this endpoint, so the licence's tenant narrows every query of the request.
        return app(CurrentTenant::class)->runAs($actor->tenantId, fn (): Response => $next($request));
    }

    /** @throws SyncException */
    private function actor(Request $request): SyncActor
    {
        $header = (string) $request->header('Authorization', '');
        if (! str_starts_with($header, 'Licence ')) {
            throw SyncException::licenceMissing();
        }
        $contents = base64_decode(trim(substr($header, strlen('Licence '))), true);
        if ($contents === false) {
            throw SyncException::licenceInvalid(LicenseStatus::Unreadable->label());
        }

        $device = (string) $request->header((string) config('sync.device_header'), '');
        if (preg_match('/^[A-Za-z0-9._-]{1,64}$/', $device) !== 1) {
            throw SyncException::deviceMissing();
        }

        $check = $this->verifier->verify($contents, config('license.public_key'), $this->clock->now(), $this->catalog->planKeys(), null, $device);
        if (! $check->isValid() || $check->license === null) {
            throw SyncException::licenceInvalid($check->status->label(), $check->status === LicenseStatus::WrongDevice ? 403 : 401);
        }
        $feature = (string) config('sync.required_feature');
        if (! $check->license->grants($feature)) {
            throw SyncException::featureMissing($feature);
        }

        if (! $check->license->isNameOnly()) {
            // The stable claim: the tenant is looked up by id, so a renamed tenant keeps working.
            $tenantId = Tenant::query()->whereKey($check->license->tenantId)->value('id');
            if ($tenantId === null) {
                throw SyncException::unknownTenant();
            }

            return new SyncActor((string) $tenantId, $device);
        }

        // DEPRECATED name-only licence (issued before `tenant_id`): still matched by name until it is reissued.
        Log::warning('sync: licence without tenant_id matched by tenant name (deprecated, reissue it with license:issue --tenant-id)', ['tenant' => $check->license->tenant, 'device' => $device]);
        $tenants = Tenant::query()->where('name', $check->license->tenant)->limit(2)->pluck('id');
        if ($tenants->isEmpty()) {
            throw SyncException::unknownTenant();
        }
        if ($tenants->count() > 1) {
            throw SyncException::ambiguousTenant();
        }

        return new SyncActor((string) $tenants->first(), $device);
    }
}
