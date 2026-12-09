<?php

namespace App\Console\Commands;

use App\Actions\Backup\FetchOffsiteBackupAction;
use App\Exceptions\Domain\BackupException;
use Illuminate\Console\Command;

class BackupFetchOffsiteCommand extends Command
{
    protected $signature = 'backup:fetch-offsite {name? : The backup file name; the newest when omitted}';

    protected $description = 'Copy a backup (file and manifest) from the off-site disk into the local backup directory, for backup:verify and backup:restore.';

    public function handle(FetchOffsiteBackupAction $fetch): int
    {
        try {
            $path = $fetch($this->argument('name'));
        } catch (BackupException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info(__('backup.command.fetched', ['file' => basename($path)]));

        return self::SUCCESS;
    }
}
