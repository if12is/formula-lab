<?php

namespace App\Console\Commands;

use App\Exceptions\Domain\DesktopExportException;
use App\Services\Desktop\DesktopSnapshotService;
use Illuminate\Console\Command;

class DesktopExportCommand extends Command
{
    protected $signature = 'desktop:export
        {--tenant= : Tenant id whose data goes into the snapshot}
        {--out= : File to write (never overwritten, mode 0600)}';

    protected $description = 'Write the offline snapshot of one tenant (the pull side of the desktop app sync): the mirrored subset, each row with its version token.';

    public function handle(DesktopSnapshotService $snapshots): int
    {
        $out = (string) $this->option('out');
        if ($out === '') {
            $this->components->error(__('desktop.command.out_required'));

            return self::FAILURE;
        }

        try {
            $result = $snapshots->export((string) $this->option('tenant'), $out);
        } catch (DesktopExportException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info(__('desktop.command.exported', ['path' => $out, 'rows' => $result['rows'], 'snapshot' => $result['snapshot_id']]));

        return self::SUCCESS;
    }
}
