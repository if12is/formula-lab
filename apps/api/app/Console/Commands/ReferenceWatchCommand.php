<?php

namespace App\Console\Commands;

use App\Enums\Etl\EtlTrigger;
use App\Enums\ReferenceData\ReferenceWatchOutcome;
use App\Enums\ReferenceData\ReferenceWatchSource;
use App\Exceptions\Domain\ReferenceWatchException;
use App\Services\ReferenceData\ReferenceWatchService;
use Illuminate\Console\Command;

/**
 * X-02 / X-03: looks at the public pages where Egyptian / WTO TBT notices and CosIng / IFRA amendments are announced and flags what changed since the last look.
 * It only records (reference_watch_checks); nothing is imported or applied, a person reads the flagged change on the reference-data screen.
 */
class ReferenceWatchCommand extends Command
{
    protected $signature = 'reference:watch
        {--source=* : Only these sources (cosing_page, ifra_amendments, wto_tbt_egypt, egypt_standards); all by default}
        {--fixture-dir= : Read <source>.html files from this directory instead of the network; the looks are recorded as synthetic (tests, demos)}
        {--scheduled : Marks the look as started by the scheduler}';

    protected $description = 'Look at the pages that announce Egyptian / WTO TBT notices and CosIng / IFRA amendments and flag what changed (never applies anything)';

    public function handle(ReferenceWatchService $service): int
    {
        $requested = (array) $this->option('source');
        $sources = $requested === [] ? ReferenceWatchSource::cases() : array_map(fn (string $value): ?ReferenceWatchSource => ReferenceWatchSource::tryFrom($value), $requested);
        if (in_array(null, $sources, true)) {
            $this->error(__('reference_data.watch.unknown_source', ['allowed' => implode(', ', ReferenceWatchSource::values())]));

            return self::FAILURE;
        }

        $fixtureDir = is_string($this->option('fixture-dir')) && $this->option('fixture-dir') !== '' ? (string) $this->option('fixture-dir') : null;
        $trigger = $this->option('scheduled') ? EtlTrigger::Schedule : EtlTrigger::Manual;
        $failed = false;

        foreach ($sources as $source) {
            try {
                $check = $service->run([$source], $trigger, $fixtureDir)[0];
            } catch (ReferenceWatchException $exception) {
                // A fixture run only covers the sources that have a file; the others are not looked at (and not logged).
                $this->line(__('reference_data.watch.command.skipped', ['source' => $source->label(), 'reason' => $exception->getMessage()]));

                continue;
            }
            $this->line(__('reference_data.watch.command.line', ['source' => $source->label(), 'outcome' => $check->outcome->label()]).($check->synthetic ? ' '.__('reference_data.watch.command.synthetic') : '').($check->error !== null ? ' ('.$check->error.')' : ''));
            $failed = $failed || $check->outcome === ReferenceWatchOutcome::Unreachable;
        }

        $open = $service->openChanges();
        $this->line(__('reference_data.watch.command.open_changes', ['count' => $open]));

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
