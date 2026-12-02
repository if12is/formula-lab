<?php

namespace App\Console\Commands;

use App\Exceptions\Domain\SanadIntegrationException;
use App\Integrations\Sanad\SanadClient;
use App\Models\Tenant;
use App\Services\Sanad\SanadPurchaseSyncService;
use Illuminate\Console\Command;

/** G-06: reads Sanad's suppliers and purchases into the read-only mirror (LAN mode). Scheduled; safe to run by hand any time. */
class SanadSyncPurchasesCommand extends Command
{
    protected $signature = 'sanad:sync-purchases {--tenant= : Only this tenant id} {--full : Read everything again, ignoring where the last run stopped}';

    protected $description = 'Read Sanad suppliers and purchases (read-only mirror, incremental)';

    public function handle(SanadClient $client, SanadPurchaseSyncService $sync): int
    {
        if (! $client->isConfigured()) {
            $this->line(__('sanad.command.sync_not_configured'));

            return self::SUCCESS;
        }

        $tenants = Tenant::query()->when($this->option('tenant') !== null, fn ($query) => $query->whereKey($this->option('tenant')))->orderBy('id')->get();
        $failed = false;

        foreach ($tenants as $tenant) {
            try {
                $result = $sync->pull($tenant->getKey(), (bool) $this->option('full'));
                $this->line(__('sanad.command.sync_done', ['tenant' => $tenant->name, 'accepted' => $result->accepted, 'conflicts' => $result->conflicts, 'pages' => $result->pages]));
            } catch (SanadIntegrationException $exception) {
                $failed = true;
                $this->error(__('sanad.command.sync_failed', ['tenant' => $tenant->name, 'reason' => $exception->getMessage()]));
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
