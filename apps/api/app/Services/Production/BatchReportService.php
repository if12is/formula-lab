<?php

namespace App\Services\Production;

use App\Actions\Production\RecordBatchReportAction;
use App\Exceptions\Domain\EngineException;
use App\Exceptions\Domain\ProductionException;
use App\Models\BatchReport;
use App\Models\ProductionBatch;
use App\Models\TradeMaterial;
use App\Models\User;
use App\Support\Engine\BatchReportEngine;
use App\Support\Engine\GapText;
use Illuminate\Support\Facades\DB;

/**
 * F-12: issues, lists and verifies the signed report of a closed batch. The document and its hash are the engine's: the formula (lines, masses),
 * the data version and the engine version are inside the hash, the issue time and the issuer are not (the same report issued twice is the same
 * hash, and the second issue returns the stored one). Verifying re-computes: the stored document's own hash, and the whole report rebuilt
 * from the stored request, both by the engine. A report with gaps is refused unless a flagged draft is asked for.
 */
final class BatchReportService
{
    /** The lang group that names what a gap is about. */
    private const GAP_SUBJECTS = 'production.report.gap_subjects';

    public function __construct(
        private readonly BatchReportInputService $inputs,
        private readonly BatchReportEngine $engine,
        private readonly RecordBatchReportAction $record,
    ) {}

    /**
     * @throws ProductionException When the batch is open or the report has gaps and a draft was not asked for.
     * @throws EngineException When the engine cannot answer.
     */
    public function issue(ProductionBatch $batch, ?User $user, bool $allowDraft): BatchReport
    {
        if ($batch->isOpen()) {
            throw ProductionException::reportBatchNotClosed($batch->batch_number);
        }

        $built = $this->inputs->build($batch, $allowDraft);
        $answer = $this->engine->build($built['request']);
        if (! $answer['ok'] || ! isset($answer['report'])) {
            throw ProductionException::reportHasGaps(implode('; ', array_map(fn (array $gap): string => GapText::sentence($gap, $built['names']), $answer['missing'])));
        }
        $report = $answer['report'];

        return DB::transaction(function () use ($batch, $built, $report, $user): BatchReport {
            // Two people pressing the button at once must not store the same signed document twice.
            ProductionBatch::query()->whereKey($batch->getKey())->lockForUpdate()->first();

            return BatchReport::query()->where('production_batch_id', $batch->getKey())->where('report_hash', $report['reportHash'])->first()
                ?? ($this->record)($batch, $built['request'], $report, $user?->getKey());
        });
    }

    /**
     * What the batch page shows: the reports on record, newest first.
     *
     * @return array<string, mixed>
     */
    public function forBatchPage(ProductionBatch $batch): array
    {
        $issued = BatchReport::query()->where('production_batch_id', $batch->getKey())->with('issuer')->orderByDesc('issued_at')->orderByDesc('id')->get();

        return [
            'can_issue' => ! $batch->isOpen(),
            'issued' => $issued->map(fn (BatchReport $row): array => [
                'id' => $row->getKey(),
                'hash' => $row->report_hash,
                'draft' => $row->draft,
                'issued_at' => $row->issued_at->toIso8601String(),
                'issued_by' => $row->issuer?->name,
                'href' => route('production.batch-reports.show', $row, false),
            ])->all(),
            'urls' => ['issue' => route('production.batches.report.store', $batch, false)],
        ];
    }

    /**
     * The report page: the document, its sources and gaps worded, and the live re-computation.
     *
     * @return array<string, mixed>
     *
     * @throws EngineException When the engine cannot answer.
     */
    public function forPage(BatchReport $report): array
    {
        $report->loadMissing(['batch.order', 'formulaVersion.formula', 'issuer']);
        $document = $report->report;
        $names = $this->names($report);
        $check = $this->engine->check($report->request, $document);

        return [
            'record' => [
                'id' => $report->getKey(),
                'issued_at' => $report->issued_at->toIso8601String(),
                'issued_by' => $report->issuer?->name,
                'batch_number' => $report->batch->batch_number,
                'order_code' => $report->batch->order->code,
                'formula_name' => $report->formulaVersion->formula->name,
                'batch_url' => route('production.batches.show', $report->batch, false),
            ],
            'report' => $document,
            'names' => $names,
            'gaps' => GapText::all($document['missing'], $names, self::GAP_SUBJECTS),
            'check' => [...$check, 'verified' => $check['bodyMatches'] && $check['recomputedMatches']],
            'urls' => ['verify' => route('production.batch-reports.verify', [], false)],
        ];
    }

    /** The report whose hash was typed or read off a printed copy; null when no report of this tenant has it. */
    public function findByHash(string $hash): ?BatchReport
    {
        return BatchReport::query()->where('report_hash', strtolower(trim($hash)))->orderByDesc('issued_at')->first();
    }

    /** @return array<string, string> Material names by id. */
    private function names(BatchReport $report): array
    {
        $ids = array_column($report->report['formula']['lines'], 'materialId');

        return TradeMaterial::query()->whereIn('id', $ids)->pluck('trade_name', 'id')->all();
    }
}
