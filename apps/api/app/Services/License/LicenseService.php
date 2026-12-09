<?php

namespace App\Services\License;

use App\Enums\License\LicenseStatus;
use App\Support\Clock\Clock;
use App\Support\License\LicenseCheck;
use App\Support\License\LicenseHighWaterMark;
use App\Support\License\LicenseVerifier;
use App\Support\License\PlanAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/**
 * Reads the installed license file and answers what this install may use. Verification is offline: the file, the public key from config and
 * the Clock. Enforcement is the config switch license.enforce (off: everything is allowed, the license is only reported).
 */
final class LicenseService
{
    public function __construct(
        private readonly LicenseVerifier $verifier,
        private readonly PlanCatalog $catalog,
        private readonly Clock $clock,
    ) {}

    /** Verifies the installed file (or the given text) now, against the high-water mark of the latest time this install has seen (U-09 clock guard). */
    public function check(?string $contents = null): LicenseCheck
    {
        $now = $this->clock->now();
        $mark = $this->highWaterMark();
        $check = $this->verifier->verify(
            $contents ?? $this->installedContents(),
            config('license.public_key'),
            $now,
            $this->catalog->planKeys(),
            config('license.tenant'),
            config('license.device_id'),
            config('license.tenant_id'),
            $mark->read(),
            (int) config('license.clock_tolerance_hours'),
        );
        if ($check->status !== LicenseStatus::ClockRolledBack) {
            $mark->advance($now);
        }

        return $check;
    }

    /** Clears a clock set-back after the time was confirmed online: the mark becomes that trusted time. */
    public function confirmOnlineTime(CarbonImmutable $trustedNow): void
    {
        $this->highWaterMark()->reset($trustedNow);
    }

    private function highWaterMark(): LicenseHighWaterMark
    {
        $path = (string) config('license.high_water_path');

        return new LicenseHighWaterMark(str_starts_with($path, '/') ? $path : Storage::disk('local')->path($path));
    }

    public function access(): PlanAccess
    {
        $check = $this->check();
        $enforced = (bool) config('license.enforce');

        if ($check->isValid() && $check->license !== null) {
            return new PlanAccess($enforced, $check->license->plan, $check->license->features, $check, true);
        }

        $fallback = $this->catalog->fallbackPlan();

        return new PlanAccess($enforced, $fallback, $this->catalog->featuresOfPlan($fallback), $check, false);
    }

    /** The absolute path of the installed license file. */
    public function installedPath(): string
    {
        $path = (string) config('license.path');

        return str_starts_with($path, '/') ? $path : Storage::disk('local')->path($path);
    }

    private function installedContents(): ?string
    {
        $path = $this->installedPath();

        if (! is_file($path)) {
            return null;
        }

        $contents = file_get_contents($path);

        return $contents === false ? null : $contents;
    }
}
