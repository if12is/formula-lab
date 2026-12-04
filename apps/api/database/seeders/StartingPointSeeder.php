<?php

namespace Database\Seeders;

use App\Actions\StartingPoints\SyncStartingPointsAction;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Loads the sourced starting points (SP-1) from the engine's data file; needs the product families, so it runs ProductFamilySeeder
 * first. Safe to run again. Run with `php artisan db:seed --class=StartingPointSeeder`.
 */
class StartingPointSeeder extends Seeder
{
    /** Serialises concurrent runs (parallel Playwright workers each seed first). */
    private const LOCK_KEY = 'starting-point-seeder';

    public function run(SyncStartingPointsAction $sync): void
    {
        $this->call(ProductFamilySeeder::class);

        DB::transaction(function () use ($sync): void {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [self::LOCK_KEY]);
            $sync();
        });
    }
}
