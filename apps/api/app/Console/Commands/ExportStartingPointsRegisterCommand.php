<?php

namespace App\Console\Commands;

use App\Actions\StartingPoints\RenderStartingPointsRegisterAction;
use Illuminate\Console\Command;

class ExportStartingPointsRegisterCommand extends Command
{
    protected $signature = 'starting-points:export';

    protected $description = 'Write the markdown source register of the starting points to plan/00-research (the data file and the database are the source).';

    public function handle(RenderStartingPointsRegisterAction $render): int
    {
        $path = (string) config('starting_points.register_path');
        file_put_contents($path, $render());
        $this->components->info($path);

        return self::SUCCESS;
    }
}
