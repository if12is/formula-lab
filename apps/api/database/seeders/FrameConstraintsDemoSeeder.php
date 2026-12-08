<?php

namespace Database\Seeders;

use App\Enums\ReferenceData\FrameLimitKind;
use App\Enums\ReferenceData\ReferenceDataset;
use App\Models\FrameFormulationLimit;
use App\Models\ReferenceImport;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo and e2e only (M-04): clearly SYNTHETIC limits for the frame formulations 1.1 and 1.3 (cream, lotion, gel) and none for 1.5 (butter), so the
 * constraints panel shows both a stored candidate and a missing one. The names and numbers stand for nothing real. Safe to run again.
 */
class FrameConstraintsDemoSeeder extends Seeder
{
    private const VERSION = 'SYNTHETIC M-04 DEMO';

    public function run(): void
    {
        DB::transaction(function (): void {
            DB::statement('select pg_advisory_xact_lock(7004)');

            if (ReferenceImport::query()->where('dataset', ReferenceDataset::FrameFormulations)->where('document_version', self::VERSION)->exists()) {
                return;
            }

            $import = ReferenceImport::factory()->create(['dataset' => ReferenceDataset::FrameFormulations, 'document_version' => self::VERSION, 'file_name' => 'synthetic-m04.html', 'rows_read' => 4, 'rows_new' => 4]);
            $own = ['first_import_id' => $import->id, 'last_import_id' => $import->id, 'source_url' => 'https://example.test/synthetic-m04'];
            $rows = [
                ['1.1', 'Synthetic M04 cream, lotion, gel', 1, 'Synthetic M04 oils class', FrameLimitKind::Max, '12.5', '12.5'],
                ['1.1', 'Synthetic M04 cream, lotion, gel', 2, 'Synthetic M04 water class', FrameLimitKind::Balance, null, 'to 100'],
                ['1.3', 'Synthetic M04 gel', 1, 'Synthetic M04 thickener class', FrameLimitKind::Max, '2', '2'],
                ['1.3', 'Synthetic M04 gel', 2, 'Synthetic M04 odd class', FrameLimitKind::Unreadable, null, 'see note'],
            ];

            foreach ($rows as [$code, $name, $position, $ingredient, $kind, $percent, $raw]) {
                FrameFormulationLimit::factory()->create(['formulation_code' => $code, 'formulation_name' => $name, 'position' => $position, 'ingredient' => $ingredient, 'limit_kind' => $kind, 'max_percent' => $percent, 'max_raw' => $raw] + $own);
            }
        });
    }
}
