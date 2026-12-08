<?php

namespace App\Console\Commands;

use App\Services\License\LicenseService;
use Illuminate\Console\Command;

class LicenseVerifyCommand extends Command
{
    protected $signature = 'license:verify {file? : License file (default: the installed one)}';

    protected $description = 'Verify a license offline with the public key only: signature, plan, tenant, device and dates. Exit code 0 only when valid.';

    public function handle(LicenseService $licenses): int
    {
        $path = $this->argument('file');
        $contents = null;
        if ($path !== null) {
            $contents = is_file($path) ? file_get_contents($path) : null;
            $contents = $contents === false ? null : $contents;
        }

        $check = $licenses->check($path === null ? null : ($contents ?? ''));

        $this->line(__('license.command.status', ['status' => $check->status->label()]));
        if ($check->license !== null) {
            foreach ($check->license->toArray() as $key => $value) {
                $this->line(sprintf('  %s: %s', $key, is_array($value) ? implode(', ', $value) : ($value ?? '-')));
            }
        }

        if ($check->license?->isNameOnly()) {
            $this->components->warn(__('license.command.name_only_deprecated'));
        }

        return $check->isValid() ? self::SUCCESS : self::FAILURE;
    }
}
