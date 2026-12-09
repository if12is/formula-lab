<?php

namespace App\Http\Controllers\Production;

use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Production\IssueBatchReportRequest;
use App\Http\Requests\Production\VerifyBatchReportRequest;
use App\Models\BatchReport;
use App\Models\ProductionBatch;
use App\Services\Exports\PrintDocumentService;
use App\Services\Production\BatchReportService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** F-12: the signed batch report of a closed batch: issue it, read and print it, and verify a hash read off a printed copy. */
class BatchReportController extends Controller
{
    public function __construct(
        private BatchReportService $reports,
        private PrintDocumentService $documents,
    ) {}

    public function store(IssueBatchReportRequest $request, ProductionBatch $batch): RedirectResponse
    {
        try {
            $report = $this->reports->issue($batch, $request->user(), $request->allowsDraft());
        } catch (BusinessRuleViolationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return to_route('production.batch-reports.show', $report)->with('success', __('production.report.issued'));
    }

    public function show(BatchReport $report): InertiaResponse
    {
        return Inertia::render('Production/BatchReports/Show', [
            ...$this->reports->forPage($report),
            'document' => $this->documents->forBatchReport($report)->toArray(),
        ]);
    }

    /** Opens the report whose hash is on a printed copy; the page it opens re-computes the hash. */
    public function verify(VerifyBatchReportRequest $request): RedirectResponse
    {
        $report = $this->reports->findByHash($request->hash());

        return $report === null
            ? back()->with('error', __('production.report.hash_not_found'))
            : to_route('production.batch-reports.show', $report);
    }
}
