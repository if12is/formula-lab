<?php

namespace App\Console\Commands;

use App\Actions\ReferenceData\ExportLicenceRegisterAction;
use App\Enums\ReferenceData\LicenceExportFormat;
use Illuminate\Console\Command;

/** E-12: prints the licence register, or writes it to a file (the committed copy is docs/licence-register.md). */
class ReferenceLicencesCommand extends Command
{
    protected $signature = 'reference:licences
        {--format=md : md, csv or json}
        {--write= : Write to this path instead of printing}
        {--locale=en : Language of the headings (en or ar)}';

    protected $description = 'Export the reference-data licence register (source, licence, attribution, share-alike, whether the data ships)';

    public function handle(ExportLicenceRegisterAction $export): int
    {
        $format = LicenceExportFormat::tryFrom((string) $this->option('format'));

        if ($format === null) {
            $this->error(__('reference_data.licences.unknown_format', ['allowed' => implode(', ', LicenceExportFormat::values())]));

            return self::FAILURE;
        }

        $previous = app()->getLocale();
        app()->setLocale((string) $this->option('locale'));
        $content = $export($format);
        app()->setLocale($previous);

        if (is_string($this->option('write')) && $this->option('write') !== '') {
            file_put_contents($this->option('write'), $content);
            $this->line(__('reference_data.licences.written', ['path' => $this->option('write')]));

            return self::SUCCESS;
        }

        $this->getOutput()->write($content);

        return self::SUCCESS;
    }
}
