<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(ComplianceRuleSetSeeder::class);
        $this->call(TaxRegimeSeeder::class);
        $this->call(LabProtocolSeeder::class);
        $this->call(ProductFamilySeeder::class);
        $this->call(StartingPointSeeder::class);
        $this->call(TierProfileSeeder::class);

        // U-01: no account is ever seeded (a seeded account would carry a known password). The first owner is made by `php artisan user:create-owner`.
    }
}
