<?php

namespace Database\Seeders;

use App\Actions\Tiers\ImportTierProfilesAction;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Loads the shipped, self-reviewed tier profiles (J-02) for the default tenant; a profile a person already saved is kept. Run with
 * `php artisan db:seed --class=TierProfileSeeder`.
 */
class TierProfileSeeder extends Seeder
{
    /** Serialises concurrent runs (parallel Playwright workers each seed first). */
    private const LOCK_KEY = 'tier-profile-seeder';

    public function run(ImportTierProfilesAction $import): void
    {
        DB::transaction(function () use ($import): void {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [self::LOCK_KEY]);
            $import();
        });
    }
}
