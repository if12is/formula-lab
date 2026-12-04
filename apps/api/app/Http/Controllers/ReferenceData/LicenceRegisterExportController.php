<?php

namespace App\Http\Controllers\ReferenceData;

use App\Actions\ReferenceData\ExportLicenceRegisterAction;
use App\Enums\ReferenceData\LicenceExportFormat;
use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

/** E-12: downloads the licence register (csv, md or json). */
class LicenceRegisterExportController extends Controller
{
    public function __construct(private ExportLicenceRegisterAction $export) {}

    public function __invoke(LicenceExportFormat $format): Response
    {
        return response(($this->export)($format), 200, [
            'Content-Type' => $format->mime(),
            'Content-Disposition' => 'attachment; filename="licence-register.'.$format->value.'"',
        ]);
    }
}
