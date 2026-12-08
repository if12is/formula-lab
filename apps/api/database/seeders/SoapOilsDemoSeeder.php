<?php

namespace Database\Seeders;

use App\Enums\ReferenceData\ReferenceDataset;
use App\Enums\ReferenceData\ReviewStatus;
use App\Enums\ReferenceData\SoapOilCategory;
use App\Models\CodexOilValue;
use App\Models\ReferenceImport;
use App\Models\SoapOilRecord;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo and e2e only (E-08): clearly SYNTHETIC soap-oil records and SYNTHETIC Codex ranges (keys soap-demo-*), so the soapformulator.com tab and its Codex
 * conflict report can be walked without the real data. The numbers stand for nothing real. Safe to run again. Run with
 * `php artisan db:seed --class=SoapOilsDemoSeeder`.
 */
class SoapOilsDemoSeeder extends Seeder
{
    private const VERSION = 'SYNTHETIC DEMO';

    public function run(): void
    {
        DB::transaction(function (): void {
            DB::statement('select pg_advisory_xact_lock(7008)');

            if (! ReferenceImport::query()->where('dataset', ReferenceDataset::SoapOils)->where('document_version', self::VERSION)->exists()) {
                $this->seed();
            }
        });
    }

    private function seed(): void
    {
        $import = ReferenceImport::factory()->create([
            'dataset' => ReferenceDataset::SoapOils, 'document_version' => self::VERSION, 'file_name' => 'synthetic-soap-oils-demo.json', 'rows_read' => 4, 'rows_new' => 4,
        ]);
        $own = ['first_import_id' => $import->id, 'last_import_id' => $import->id, 'source_url' => 'https://example.test/synthetic-soap-demo', 'retrieved_at' => '2026-12-08'];

        $records = [
            ['soap-demo-agree', 'Synthetic demo oil (agrees)', SoapOilCategory::Oil, ['sap_min' => '100', 'sap_max' => '110', 'primary_is_codex' => true]],
            ['soap-demo-clash', 'Synthetic demo oil (clashes)', SoapOilCategory::Oil, ['sap_typical' => '150', 'disputed_note' => 'SYNTHETIC caution note']],
            ['soap-demo-partial', 'Synthetic demo butter (partial)', SoapOilCategory::Butter, ['iodine_min' => '30', 'iodine_max' => '40', 'not_for_soap_note' => 'SYNTHETIC reason']],
            ['soap-demo-silent', 'Synthetic demo wax (no Codex)', SoapOilCategory::Wax, []],
        ];
        foreach ($records as [$key, $name, $category, $values]) {
            SoapOilRecord::factory()->create(['oil_key' => $key, 'name' => $name, 'category' => $category] + $values + $own);
        }

        foreach ([['soap-demo-agree', 'sap', '100', '110'], ['soap-demo-clash', 'sap', '140', '149'], ['soap-demo-partial', 'iodine', '35', '60']] as [$oil, $property, $min, $max]) {
            CodexOilValue::factory()->create([
                'oil_key' => $oil, 'oil_name' => $oil, 'property' => $property, 'min_value' => $min, 'max_value' => $max, 'unit' => 'synthetic unit',
                'source_page' => 'SYNTHETIC p. 0', 'review_status' => ReviewStatus::Reviewed, 'first_import_id' => $import->id, 'last_import_id' => $import->id,
            ]);
        }
    }
}
