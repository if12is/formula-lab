<?php

namespace App\Http\Controllers\UsageRanges;

use App\Http\Controllers\Controller;
use App\Services\UsageRanges\UsageRangePageService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** E-06: read-only browser of the reported usage ranges (min / median / max % per substance and product category) read from EPA CPDat. */
class UsageRangeController extends Controller
{
    public function __construct(private UsageRangePageService $page) {}

    public function index(Request $request): InertiaResponse
    {
        return Inertia::render('StartingPoints/UsageRanges', $this->page->page($request));
    }
}
