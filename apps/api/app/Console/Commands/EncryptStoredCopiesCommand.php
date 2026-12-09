<?php

namespace App\Console\Commands;

use App\Actions\Crypto\RewriteStoredCopiesAction;
use App\Enums\Crypto\StoredCopiesDirection;
use App\Exceptions\Domain\CompositionCryptoException;
use Illuminate\Console\Command;

class EncryptStoredCopiesCommand extends Command
{
    protected $signature = 'crypto:encrypt-stored-copies {--dry-run : Check every stored copy and report, without writing} {--tenant= : Only this tenant id} {--open : Reverse: open the sealed copies back to plain values (needs the same keys)}';

    protected $description = 'Encrypt the stored copies of a formulation (production snapshots, cost approvals, publications, Sanad outbox payloads, lab and process notes) saved before encryption at rest';

    public function handle(RewriteStoredCopiesAction $rewrite): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $tenant = $this->option('tenant');
        try {
            $report = $rewrite((bool) $this->option('open') ? StoredCopiesDirection::Open : StoredCopiesDirection::Seal, $dryRun, is_string($tenant) && $tenant !== '' ? $tenant : null);
        } catch (CompositionCryptoException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $dryRun && $this->warn(__('crypto.command.dry_run'));
        $this->info(__('crypto.command.stored_summary', ['scanned' => $report->scanned, 'pending' => $report->pending, 'rewritten' => $report->rewritten, 'done' => $report->alreadyDone]));
        foreach ($report->failures as $failure) {
            $this->error(__('crypto.command.stored_failure', ['column' => $failure['column'], 'id' => $failure['id'], 'reason' => $failure['reason']]));
        }
        $report->succeeded() && ! $dryRun && $this->info(__('crypto.command.stored_ok'));

        return $report->succeeded() ? self::SUCCESS : self::FAILURE;
    }
}
