<?php

namespace Database\Seeders;

use App\Enums\ReferenceData\CosingAnnex;
use App\Enums\ReferenceData\IfraLimitKind;
use App\Enums\ReferenceData\ReferenceDataset;
use App\Models\CosingEntry;
use App\Models\IfraCategory;
use App\Models\IfraProductType;
use App\Models\IfraStandard;
use App\Models\IfraStandardLimit;
use App\Models\ReferenceImport;
use Illuminate\Database\Seeder;

/**
 * Demo and e2e only: a handful of clearly SYNTHETIC reference-data rows (fictional names, fictional numbers, source "SYNTHETIC DEMO") so the
 * read-only screen can be walked in a browser without the real imports. They stand for nothing real. Safe to run again.
 * Run with `php artisan db:seed --class=ReferenceDataDemoSeeder`.
 */
class ReferenceDataDemoSeeder extends Seeder
{
    private const VERSION = 'SYNTHETIC DEMO';

    public function run(): void
    {
        if (CosingEntry::query()->where('document_version', self::VERSION)->exists()) {
            return;
        }

        $import = fn (ReferenceDataset $dataset, int $rows): ReferenceImport => ReferenceImport::factory()->create([
            'dataset' => $dataset, 'document_version' => self::VERSION, 'file_name' => 'synthetic-demo', 'rows_read' => $rows, 'rows_new' => $rows,
        ]);
        $cosingImports = [];
        foreach ([CosingAnnex::II, CosingAnnex::III, CosingAnnex::V] as $annex) {
            $cosingImports[$annex->value] = $import(ReferenceDataset::forAnnex($annex), 2);
        }
        $standardsImport = $import(ReferenceDataset::IfraStandards, 2);
        $categoriesImport = $import(ReferenceDataset::IfraCategories, 6);

        $cosing = [
            [CosingAnnex::III, '1', 'Synthetic demo alpha', '50-00-0', '0.5', '0.5 %'],
            [CosingAnnex::III, '2', 'Synthetic demo beta', '56-81-5', null, "(a) 2%\n(b) 4%"],
            [CosingAnnex::V, '1', 'Synthetic demo preservative', '64-17-5', '1', '1 %'],
            [CosingAnnex::II, '1', 'Synthetic demo prohibited substance', null, null, null],
        ];

        foreach ($cosing as [$annex, $ref, $name, $cas, $percent, $raw]) {
            CosingEntry::factory()->create([
                'annex' => $annex, 'ref_number' => $ref, 'entry_key' => $ref.':demo'.$annex->value, 'chemical_name' => $name,
                'inci_name' => strtoupper($name), 'cas_raw' => $cas, 'cas_numbers' => $cas === null ? [] : [$cas],
                'max_percent' => $percent, 'max_concentration_raw' => $raw, 'document_version' => self::VERSION,
                'source_url' => 'https://example.test/synthetic-demo', 'row_hash' => hash('sha256', $name),
                'first_import_id' => $cosingImports[$annex->value]->id, 'last_import_id' => $cosingImports[$annex->value]->id,
            ]);
        }

        $limited = IfraStandard::factory()->create(['name' => 'Synthetic demo limited ingredient', 'cas_numbers' => ['50-00-0'], 'cas_text' => '50-00-0', 'document_version' => self::VERSION, 'first_import_id' => $standardsImport->id, 'last_import_id' => $standardsImport->id]);
        foreach (['4' => ['2.2', IfraLimitKind::Limit], '5A' => [null, IfraLimitKind::SeeNotebox], '9' => [null, IfraLimitKind::NoRestriction], '10A' => ['5', IfraLimitKind::Limit], '10B' => [null, IfraLimitKind::NotStated]] as $category => [$percent, $kind]) {
            IfraStandardLimit::factory()->create(['ifra_standard_id' => $limited->id, 'category_code' => $category, 'kind' => $kind, 'limit_percent' => $percent]);
        }
        IfraStandard::factory()->create(['name' => 'Synthetic demo prohibited ingredient', 'cas_numbers' => ['56-81-5'], 'cas_text' => '56-81-5', 'types' => ['prohibition'], 'type_raw' => 'PROHIBITION', 'document_version' => self::VERSION, 'first_import_id' => $standardsImport->id, 'last_import_id' => $standardsImport->id]);

        foreach ([['4', '4', 1, 'Synthetic demo fine fragrance'], ['9', '9', 2, 'Synthetic demo rinse-off products'], ['10A', '10', 3, 'Synthetic demo household products']] as [$code, $group, $position, $description]) {
            IfraCategory::factory()->create(['code' => $code, 'group_code' => $group, 'position' => $position, 'description' => $description, 'document_version' => self::VERSION, 'last_import_id' => $categoriesImport->id]);
            IfraProductType::factory()->create(['category_code' => $code, 'product_type' => "Synthetic demo product type {$code}", 'document_version' => self::VERSION, 'first_import_id' => $categoriesImport->id, 'last_import_id' => $categoriesImport->id]);
        }
    }
}
