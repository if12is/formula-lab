<?php

namespace App\Http\Controllers\ReferenceData;

use App\Actions\ReferenceData\AcknowledgeReferenceWatchChangeAction;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReferenceData\AcknowledgeReferenceWatchChangeRequest;
use App\Models\ReferenceWatchCheck;
use Illuminate\Http\RedirectResponse;

/** X-02 / X-03: a person marks a flagged change of a watched page as read. Nothing else here writes; the watch itself runs from the command line. */
class ReferenceWatchController extends Controller
{
    public function acknowledge(AcknowledgeReferenceWatchChangeRequest $request, ReferenceWatchCheck $check, AcknowledgeReferenceWatchChangeAction $acknowledge): RedirectResponse
    {
        try {
            $acknowledge($check, $request->user()?->getKey(), $request->validated('note'));
        } catch (BusinessRuleViolationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', __('reference_data.watch.acknowledged'));
    }
}
