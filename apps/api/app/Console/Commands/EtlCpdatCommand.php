<?php

namespace App\Console\Commands;

use App\Exceptions\Domain\UsageRangeImportException;
use App\Services\UsageRanges\CpdatImportService;
use Illuminate\Console\Command;

/** E-06: reads the EPA CPDat (ChemExpo) composition download and stores min / median / max reported % w/w per substance and product category. Safe to run again any time. */
class EtlCpdatCommand extends Command
{
    protected $signature = 'etl:cpdat
        {--file= : Read this ChemExpo_bulk_composition_chemicals zip instead of downloading}
        {--force : Import even when the file is identical to the last import\'s}
        {--dry-run : Read, compute and report, but keep nothing}';

    protected $description = 'Import reported usage ranges (min, median, max % per substance and product category) from the EPA CPDat composition download';

    public function handle(CpdatImportService $service): int
    {
        try {
            $result = $service->import($this->option('file'), (bool) $this->option('force'), (bool) $this->option('dry-run'));
        } catch (UsageRangeImportException $exception) {
            $this->error(__('usage_ranges.command.failed', ['reason' => $exception->getMessage()]));

            return self::FAILURE;
        }

        $import = $result['import'];

        if ($result['unchanged']) {
            $this->line(__('usage_ranges.command.unchanged', ['sha' => substr($import->file_sha256, 0, 12)]));

            return self::SUCCESS;
        }

        $this->line(__($result['dryRun'] ? 'usage_ranges.command.dry_run_done' : 'usage_ranges.command.done', [
            'read' => $import->rows_read,
            'scope' => $import->rows_in_scope,
            'used' => $import->rows_used,
            'groups' => $result['groups'],
            'new' => $import->groups_new,
            'changed' => $import->groups_changed,
            'removed' => $import->groups_removed,
            'unchanged' => $import->groups_unchanged,
            'sha' => substr($import->file_sha256, 0, 12),
        ]));

        foreach ($import->rows_excluded as $reason => $count) {
            $this->line('  '.__('usage_ranges.command.excluded', ['reason' => __("usage_ranges.excluded.{$reason}"), 'count' => $count]));
        }

        return self::SUCCESS;
    }
}
