<?php

namespace App\Console\Commands;

use App\Actions\StartingPoints\BuildCpdatStartingRangesAction;
use App\Support\StartingPoints\StartingPointsFile;
use Illuminate\Console\Command;

/** SP-2: rebuilds the CPDat-derived ranges of the starting-points data file from the usage ranges (E-06). Without --write it only reports. */
class StartingPointsCpdatCommand extends Command
{
    protected $signature = 'starting-points:cpdat {--write : Write the ranges into packages/engine/data/starting-points/starting-points.json}';

    protected $description = 'Build starting-point ranges from the reported usage ranges (EPA CPDat) for the roles in cpdat-picks.json';

    public function handle(BuildCpdatStartingRangesAction $build, StartingPointsFile $file): int
    {
        $picks = json_decode((string) file_get_contents((string) config('starting_points.cpdat.picks_path')), true, 512, JSON_THROW_ON_ERROR)['picks'];
        $result = $build($picks);

        if ($result['source'] === null) {
            $this->error(__('starting_points.cpdat.no_import'));

            return self::FAILURE;
        }

        $this->line(__('starting_points.cpdat.built', ['ranges' => count($result['ranges']), 'skipped' => count($result['skipped'])]));

        foreach ($result['skipped'] as $skip) {
            $this->line('  '.__('starting_points.cpdat.skipped', ['pick' => $skip['pick'], 'reason' => __("starting_points.cpdat.reasons.{$skip['reason']}")]));
        }

        if ($this->option('write')) {
            $file->replaceCpdat($result['source'], $result['ranges']);
            $this->line(__('starting_points.cpdat.written', ['path' => (string) config('starting_points.data_path')]));
        }

        return self::SUCCESS;
    }
}
