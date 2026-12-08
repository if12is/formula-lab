<?php

namespace App\Console\Commands;

use App\Exceptions\Domain\LicenseException;
use App\Services\License\LicenseIssuingService;
use Illuminate\Console\Command;

class LicenseIssueCommand extends Command
{
    protected $signature = 'license:issue
        {--tenant= : Tenant the license belongs to}
        {--tenant-id= : Stable tenant id (tenants.id, a UUID) carried in the signed claims; without it the license is matched by name only (deprecated)}
        {--plan= : Plan key (config/plans.php)}
        {--issued-at= : UTC time, e.g. 2026-12-01T00:00:00Z}
        {--expires-at= : UTC time, e.g. 2027-12-01T00:00:00Z}
        {--features=* : Feature keys (comma separated or repeated); default: every feature of the plan}
        {--device= : Bind the license to one device id}
        {--out= : File to write the license to (never overwritten)}';

    protected $description = 'Owner side: sign a license with the private key at LICENSE_PRIVATE_KEY_PATH. The dates are passed in, never taken from the clock.';

    public function handle(LicenseIssuingService $issuing): int
    {
        $out = (string) $this->option('out');
        if ($out === '' || file_exists($out)) {
            $this->components->error(__('license.command.out_required'));

            return self::FAILURE;
        }

        $features = array_values(array_filter(array_map('trim', explode(',', implode(',', (array) $this->option('features'))))));

        try {
            $text = $issuing->issue(
                config('license.private_key_path'),
                (string) $this->option('tenant'),
                (string) $this->option('plan'),
                (string) $this->option('issued-at'),
                (string) $this->option('expires-at'),
                $features === [] ? null : $features,
                $this->option('device') !== null ? (string) $this->option('device') : null,
                ($this->option('tenant-id') ?? '') !== '' ? (string) $this->option('tenant-id') : null,
            );
        } catch (LicenseException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        if (($this->option('tenant-id') ?? '') === '') {
            $this->components->warn(__('license.command.name_only_deprecated'));
        }

        file_put_contents($out, $text);
        $this->components->info(__('license.command.issued', ['path' => $out]));

        return self::SUCCESS;
    }
}
