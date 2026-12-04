<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\License\LicenseScreenService;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** U-09/W-01: the license screen: status, plan, expiry and the features the installed license carries. Read only; the file is installed on the server. */
class LicenseController extends Controller
{
    public function __construct(private LicenseScreenService $screenService) {}

    public function show(): InertiaResponse
    {
        return Inertia::render('Settings/License', $this->screenService->screen());
    }
}
