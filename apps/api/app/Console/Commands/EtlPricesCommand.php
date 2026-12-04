<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\TracksEtlRun;
use App\Enums\Etl\EtlJob;
use App\Exceptions\Domain\SanadIntegrationException;
use App\Integrations\Sanad\SanadClient;
use App\Models\Tenant;
use App\Services\Sanad\SanadPurchaseSyncService;
use Illuminate\Console\Command;

/**
 * V-03: the daily price sync. Prices come from Sanad (suppliers and purchases are Sanad's, G-06): this reads what changed there since the last pull into the
 * read-only mirror the material prices are taken from, and leaves an audited run in etl_runs (the hourly `sanad:sync-purchases` stays for freshness; this is the
 * run the owner can see, with its locking and failure warning). Until the LAN address and token are set the run is recorded as skipped, not as a success.
 */
class EtlPricesCommand extends Command
{
    use TracksEtlRun;

    protected $signature = 'etl:prices
        {--tenant= : Only this tenant id}
        {--scheduled : Marks the run as started by the scheduler (the run history says so)}';

    protected $description = 'Daily price sync: read Sanad suppliers and purchases (the source of material prices) and record the run';

    public function handle(SanadClient $client, SanadPurchaseSyncService $sync): int
    {
        return $this->trackEtlRun(EtlJob::Prices, function () use ($client, $sync): int {
            if (! $client->isConfigured()) {
                $this->skipEtl('not_configured', __('sanad.command.sync_not_configured'));

                return self::SUCCESS;
            }

            $tenants = Tenant::query()->when($this->option('tenant') !== null, fn ($query) => $query->whereKey($this->option('tenant')))->orderBy('id')->get();
            $totals = ['tenants' => 0, 'accepted' => 0, 'conflicts' => 0, 'pages' => 0];

            foreach ($tenants as $tenant) {
                try {
                    $result = $sync->pull($tenant->getKey());
                    $totals['tenants']++;
                    $totals['accepted'] += $result->accepted;
                    $totals['conflicts'] += $result->conflicts;
                    $totals['pages'] += $result->pages;
                    $this->line(__('sanad.command.sync_done', ['tenant' => $tenant->name, 'accepted' => $result->accepted, 'conflicts' => $result->conflicts, 'pages' => $result->pages]));
                } catch (SanadIntegrationException $exception) {
                    $this->failEtl(__('sanad.command.sync_failed', ['tenant' => $tenant->name, 'reason' => $exception->getMessage()]));
                }
            }

            $this->etlContext?->note('prices', $totals);

            return $this->etlExitCode();
        });
    }
}
