<?php

namespace App\Actions\License;

use App\Exceptions\Domain\LicenseException;
use App\Services\License\PlanCatalog;
use App\Support\License\License;
use App\Support\License\LicenseSigner;
use Illuminate\Support\Str;

/** Builds the claims of a license from what the owner asked for and signs them. The dates are passed in (this never reads the clock). */
final class IssueLicenseAction
{
    public function __construct(private readonly PlanCatalog $catalog, private readonly LicenseSigner $signer) {}

    /**
     * @param  list<string>|null  $features  null = every feature of the plan (config/plans.php)
     * @param  string|null  $tenantId  the stable tenants.id (UUID); null issues a name-only licence (deprecated)
     * @return string the license file text
     *
     * @throws LicenseException
     */
    public function __invoke(string $secretKey, string $tenant, string $plan, string $issuedAt, string $expiresAt, ?array $features = null, ?string $device = null, ?string $tenantId = null): string
    {
        if (trim($tenant) === '') {
            throw LicenseException::emptyTenant();
        }
        if ($tenantId !== null && ! Str::isUuid($tenantId)) {
            throw LicenseException::invalidTenantId($tenantId);
        }
        if (! in_array($plan, $this->catalog->planKeys(), true)) {
            throw LicenseException::unknownPlan($plan);
        }

        $granted = $features ?? $this->catalog->featuresOfPlan($plan);
        foreach ($granted as $feature) {
            if (! in_array($feature, $this->catalog->featureKeys(), true)) {
                throw LicenseException::unknownFeature($feature);
            }
        }

        $issued = LicenseSigner::parseDate($issuedAt) ?? throw LicenseException::invalidDate('issued_at', $issuedAt);
        $expires = LicenseSigner::parseDate($expiresAt) ?? throw LicenseException::invalidDate('expires_at', $expiresAt);
        if ($expires->lte($issued)) {
            throw LicenseException::expiryNotAfterIssue();
        }

        $unique = array_values(array_unique($granted));
        sort($unique);

        return $this->signer->sign(new License(trim($tenant), $plan, $unique, $issued, $expires, $device !== null && $device !== '' ? $device : null, $tenantId), $secretKey);
    }
}
