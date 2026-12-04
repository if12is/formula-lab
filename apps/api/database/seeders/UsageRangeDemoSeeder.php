<?php

namespace Database\Seeders;

use App\Enums\UsageRanges\UsageRangeLevel;
use App\Models\UsageRange;
use App\Models\UsageRangeImport;
use Illuminate\Database\Seeder;

/**
 * Demo and e2e only: a handful of clearly SYNTHETIC usage ranges (fictional substances, fictional numbers) so the usage-ranges screen can be
 * walked in a browser without the 1 GB CPDat download. They stand for nothing real. Safe to run again.
 * Run with `php artisan db:seed --class=UsageRangeDemoSeeder`.
 */
class UsageRangeDemoSeeder extends Seeder
{
    private const VERSION = 'SYNTHETIC DEMO';

    public function run(): void
    {
        if (UsageRangeImport::query()->where('document_version', self::VERSION)->exists()) {
            return;
        }

        $import = UsageRangeImport::factory()->create([
            'document_version' => self::VERSION, 'file_name' => 'synthetic-demo', 'rows_read' => 100, 'rows_in_scope' => 40, 'rows_used' => 30,
            'rows_excluded' => ['not_reported' => 6, 'one_sided' => 4], 'groups_new' => 4,
        ]);

        $rows = [
            ['Synthetic demo salt', 'DEMO-1', 'Personal care', 'hair styling and care', 'shampoo', UsageRangeLevel::Type, 24, '0.5', '1.5', '3'],
            ['Synthetic demo salt', 'DEMO-1', 'Personal care', 'hair styling and care', '', UsageRangeLevel::Family, 31, '0.5', '1.8', '3.5'],
            ['Synthetic demo solvent', 'DEMO-2', 'Cleaning products and household care', 'dishwashing', 'dish soap', UsageRangeLevel::Type, 18, '2', '4', '8'],
            ['Synthetic demo thickener', 'DEMO-3', 'Cleaning products and household care', 'laundry', 'detergent', UsageRangeLevel::Type, 7, '0.1', '0.2', '0.4'],
        ];

        foreach ($rows as [$name, $key, $general, $family, $type, $level, $records, $min, $median, $max]) {
            UsageRange::factory()->create([
                'level' => $level, 'substance_key' => $key, 'dtxsid' => null, 'cas' => null, 'substance_name' => $name,
                'puc_general_category' => $general, 'puc_product_family' => $family, 'puc_product_type' => $type,
                'n_records' => $records, 'n_documents' => max(1, intdiv($records, 2)), 'n_sources' => 2,
                'min_percent' => $min, 'median_percent' => $median, 'max_percent' => $max,
                'first_import_id' => $import->getKey(), 'last_import_id' => $import->getKey(),
            ]);
        }
    }
}
