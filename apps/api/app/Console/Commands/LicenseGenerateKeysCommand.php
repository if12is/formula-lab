<?php

namespace App\Console\Commands;

use App\Exceptions\Domain\LicenseException;
use App\Services\License\LicenseIssuingService;
use Illuminate\Console\Command;

class LicenseGenerateKeysCommand extends Command
{
    protected $signature = 'license:generate-keys {secret_key_path : Where to write the private key (outside the repository; never overwritten)}';

    protected $description = 'Owner side: generate the Ed25519 license key pair. The private key goes to the given file, the public key is printed for LICENSE_PUBLIC_KEY.';

    public function handle(LicenseIssuingService $issuing): int
    {
        try {
            $public = $issuing->generateKeyPair((string) $this->argument('secret_key_path'));
        } catch (LicenseException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->line(__('license.command.keys_generated', ['path' => $this->argument('secret_key_path')]));
        $this->line('LICENSE_PUBLIC_KEY='.$public);

        return self::SUCCESS;
    }
}
