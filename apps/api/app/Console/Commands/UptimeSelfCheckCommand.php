<?php

namespace App\Console\Commands;

use App\Services\Monitoring\UptimeSelfCheckService;
use Illuminate\Console\Command;

class UptimeSelfCheckCommand extends Command
{
    protected $signature = 'monitoring:self-check {--json : Print the public report as JSON}';

    protected $description = 'Run the readiness checks, log the result and exit non-zero when the app is not ready';

    public function handle(UptimeSelfCheckService $selfCheck): int
    {
        $report = $selfCheck->run();

        if ($this->option('json')) {
            $this->line((string) json_encode($report->toPublicArray(), JSON_UNESCAPED_UNICODE));
        } else {
            foreach ($report->results as $result) {
                $this->line(__('system_health.command.line', ['check' => $result->key->label(), 'status' => $result->status->label(), 'detail' => $result->detail]));
            }
            $this->line(__('system_health.command.overall', ['status' => $report->overall->label()]));
        }

        return $report->ready ? self::SUCCESS : self::FAILURE;
    }
}
