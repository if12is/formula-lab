<?php

namespace Database\Seeders;

use App\Enums\Etl\EtlJob;
use App\Enums\Etl\EtlRunStatus;
use App\Enums\Etl\EtlTrigger;
use App\Enums\ReferenceData\CodexStandard;
use App\Enums\ReferenceData\FrameLimitKind;
use App\Enums\ReferenceData\ReferenceDataset;
use App\Enums\ReferenceData\ReviewStatus;
use App\Models\CodexOilValue;
use App\Models\DidEntry;
use App\Models\EtlRun;
use App\Models\FrameFormulationLimit;
use App\Models\ReferenceImport;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo and e2e only (E-02, E-05, E-11, V-03): clearly SYNTHETIC Codex ranges, DID entries, import quality reports and etl runs, so the new tabs of the
 * reference-data screen can be walked without the real sources (which could not be opened). Fictional names and numbers, version "SYNTHETIC DEMO";
 * they stand for nothing real. Safe to run again. Run with `php artisan db:seed --class=ReferenceDataExtensionsDemoSeeder`.
 */
class ReferenceDataExtensionsDemoSeeder extends Seeder
{
    private const VERSION = 'SYNTHETIC DEMO';

    public function run(): void
    {
        // Several e2e workers seed at once: the lock makes the second one wait, then see the rows and stop.
        DB::transaction(function (): void {
            DB::statement('select pg_advisory_xact_lock(7002)');

            if (! CodexOilValue::query()->where('document_version', self::VERSION)->exists()) {
                $this->seed();
            }
        });
    }

    private function seed(): void
    {

        $quality = fn (int $read, int $new, int $changed, int $removed, array $conflicts, array $nulls): array => [
            'generated_on' => '2026-12-04',
            'counts' => ['read' => $read, 'new' => $new, 'changed' => $changed, 'removed' => $removed, 'unchanged' => $read - $new - $changed],
            'previous' => null,
            'current_rows' => $read,
            'nulls' => $nulls,
            'conflicts' => ['count' => count($conflicts), 'listed' => $conflicts],
            'needs_attention' => $conflicts !== [] || $removed > 0,
        ];

        $codexImport = ReferenceImport::factory()->create([
            'dataset' => ReferenceDataset::CodexOils, 'document_version' => self::VERSION, 'file_name' => 'synthetic-codex-demo.csv', 'rows_read' => 4, 'rows_new' => 4,
            'gaps' => ['no_range' => ['cxs_210 synthetic-demo-oil fa:C12:0'], 'needs_review' => 3],
            'quality' => $quality(4, 4, 0, 0, [], [['field' => 'min_value', 'null' => 1, 'total' => 4], ['field' => 'max_value', 'null' => 1, 'total' => 4]]),
        ]);
        $didImport = ReferenceImport::factory()->create([
            'dataset' => ReferenceDataset::DidList, 'document_version' => self::VERSION, 'file_name' => 'synthetic-did-demo.csv', 'rows_read' => 2, 'rows_new' => 2,
            'gaps' => ['without_cas' => ['SYN-DEMO-2'], 'needs_review' => 1],
            'quality' => $quality(2, 2, 0, 0, [['kind' => 'did_on_prohibited', 'label' => '50-00-0 (SYN-DEMO-1)', 'detail' => 'CosIng Annex II #1']], [['field' => 'cas_raw', 'null' => 1, 'total' => 2], ['field' => 'parameter_value', 'null' => 1, 'total' => 3]]),
        ]);

        $codex = [
            [CodexStandard::Cxs210, 'synthetic-demo-oil', 'Synthetic demo oil', 'sap', '100', '110', 'p. 7', true],
            [CodexStandard::Cxs210, 'synthetic-demo-oil', 'Synthetic demo oil', 'density', '0.9', '0.95', 'p. 7', false],
            [CodexStandard::Cxs210, 'synthetic-demo-oil', 'Synthetic demo oil', 'fa:C12:0', null, null, 'p. 8', false],
            [CodexStandard::Cxs211, 'synthetic-demo-fat', 'Synthetic demo fat', 'iodine', '40', '50', 'p. 3', false],
        ];

        foreach ($codex as [$standard, $key, $name, $property, $min, $max, $page, $reviewed]) {
            CodexOilValue::factory()->create([
                'standard' => $standard, 'oil_key' => $key, 'oil_name' => $name, 'property' => $property, 'min_value' => $min, 'max_value' => $max,
                'raw_text' => $min === null ? 'max: ND' : null, 'source_page' => $page, 'document_version' => self::VERSION,
                'review_status' => $reviewed ? ReviewStatus::Reviewed : ReviewStatus::NeedsReview, 'reviewed_by' => $reviewed ? 'Synthetic reviewer' : null,
                'reviewed_on' => $reviewed ? '2026-12-04' : null, 'first_import_id' => $codexImport->id, 'last_import_id' => $codexImport->id,
            ]);
        }

        DidEntry::factory()->create([
            'did_number' => 'SYN-DEMO-1', 'name' => 'Synthetic demo ingredient one', 'cas_raw' => '50-00-0', 'cas_numbers' => ['50-00-0'], 'document_version' => self::VERSION,
            'parameters' => [
                'param_one' => ['label' => 'Synthetic parameter one', 'value' => '12.5', 'raw' => '12.5', 'unit' => 'synthetic unit', 'page' => 'p. 1'],
                'param_two' => ['label' => 'Synthetic parameter two', 'value' => null, 'raw' => '<1', 'unit' => 'synthetic unit', 'page' => 'p. 1'],
            ],
            'first_import_id' => $didImport->id, 'last_import_id' => $didImport->id,
        ]);
        DidEntry::factory()->create([
            'did_number' => 'SYN-DEMO-2', 'name' => 'Synthetic demo ingredient two', 'document_version' => self::VERSION, 'review_status' => ReviewStatus::Reviewed, 'reviewed_by' => 'Synthetic reviewer',
            'parameters' => ['param_one' => ['label' => 'Synthetic parameter one', 'value' => '3', 'raw' => '3', 'unit' => 'synthetic unit', 'page' => 'p. 2']],
            'first_import_id' => $didImport->id, 'last_import_id' => $didImport->id,
        ]);

        $frameImport = ReferenceImport::factory()->create([
            'dataset' => ReferenceDataset::FrameFormulations, 'document_version' => self::VERSION, 'file_name' => 'synthetic-frame-demo.html', 'rows_read' => 4, 'rows_new' => 4,
            'gaps' => ['formulations_listed' => 3, 'formulations_read' => 2, 'balance_rows' => 1, 'unreadable_value' => ['SYN-91.1 Synthetic odd class: "3,"'], 'basis_not_stated' => ['SYN-91.2'], 'coverage_by_category' => ['91|Synthetic category A|2|2', '92|Synthetic category B|1|0']],
            'quality' => $quality(4, 4, 0, 0, [], [['field' => 'max_percent', 'null' => 2, 'total' => 4]]),
        ]);
        $frame = [
            ['91.1', 'Synthetic formulation one', 'Synthetic alpha class', FrameLimitKind::Max, '2.5', '2.5', 'w/w'],
            ['91.1', 'Synthetic formulation one', 'Synthetic water', FrameLimitKind::Balance, null, 'to 100', 'w/w'],
            ['91.1', 'Synthetic formulation one', 'Synthetic odd class', FrameLimitKind::Unreadable, null, '3,', 'w/w'],
            ['91.2', 'Synthetic formulation two', 'Synthetic gamma class', FrameLimitKind::Max, '0.5', '0.5', null],
        ];

        foreach ($frame as $position => [$code, $name, $ingredient, $kind, $max, $raw, $basis]) {
            FrameFormulationLimit::factory()->create([
                'category_code' => '91', 'category_name' => 'Synthetic category A', 'formulation_code' => $code, 'formulation_name' => $name, 'position' => $position + 1,
                'ingredient' => $ingredient, 'limit_kind' => $kind, 'max_percent' => $max, 'max_raw' => $raw, 'basis' => $basis,
                'max_header' => $basis === null ? 'Maximum concentration' : 'Maximum concentration (% w/w)', 'document_version' => self::VERSION,
                'first_import_id' => $frameImport->id, 'last_import_id' => $frameImport->id,
            ]);
        }

        $runs = [
            [EtlJob::Cosing, EtlTrigger::Schedule, EtlRunStatus::Succeeded, '2026-12-01 03:30:00', ['datasets' => [['dataset' => 'cosing_annex_iii', 'rows_read' => 381, 'rows_new' => 0, 'rows_changed' => 2, 'rows_removed' => 1]]], null],
            [EtlJob::Prices, EtlTrigger::Schedule, EtlRunStatus::Failed, '2026-12-03 04:10:00', ['failures' => ['SYNTHETIC DEMO: Sanad did not answer']], 'SYNTHETIC DEMO: Sanad did not answer (HTTP 503)'],
            [EtlJob::Prices, EtlTrigger::Schedule, EtlRunStatus::Skipped, '2026-12-02 04:10:00', ['skipped' => 'locked'], null],
            [EtlJob::Codex, EtlTrigger::Manual, EtlRunStatus::Succeeded, '2026-12-04 09:00:00', ['datasets' => [['dataset' => 'codex_oils', 'rows_read' => 4, 'rows_new' => 4, 'rows_changed' => 0, 'rows_removed' => 0]]], null],
        ];

        foreach ($runs as [$job, $trigger, $status, $at, $summary, $reason]) {
            EtlRun::factory()->create(['job' => $job, 'trigger' => $trigger, 'status' => $status, 'started_at' => $at, 'finished_at' => $at, 'duration_ms' => 1200, 'summary' => $summary, 'failure_reason' => $reason]);
        }
    }
}
