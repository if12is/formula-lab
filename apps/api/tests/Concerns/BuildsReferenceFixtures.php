<?php

namespace Tests\Concerns;

use App\Support\Clock\Clock;
use App\Support\Clock\FixedClock;
use App\Support\ReferenceData\PdfTextExtractor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * Reads the committed SYNTHETIC fixtures of tests/fixtures/reference-data (invented rows, never real CosIng or IFRA data) and builds the
 * .xlsx archive the IFRA overview comes in out of their XML parts.
 */
trait BuildsReferenceFixtures
{
    protected function fixturePath(string $name): string
    {
        return base_path("tests/fixtures/reference-data/{$name}");
    }

    protected function fixtureText(string $name): string
    {
        return (string) file_get_contents($this->fixturePath($name));
    }

    /** Version 1 keeps its strings in sharedStrings.xml (as the real file does); version 2 writes them inline. */
    protected function buildIfraOverview(int $version): string
    {
        $path = tempnam(sys_get_temp_dir(), 'ifra-fixture').'.xlsx';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFile($this->fixturePath("ifra-overview-v{$version}-sheet1.xml"), 'xl/worksheets/sheet1.xml');

        if ($version === 1) {
            $zip->addFile($this->fixturePath('ifra-overview-v1-sharedStrings.xml'), 'xl/sharedStrings.xml');
        }

        $zip->close();

        return $path;
    }

    protected function freezeClock(string $moment = '2030-04-05 10:00:00'): void
    {
        $this->app->instance(Clock::class, new FixedClock(CarbonImmutable::parse($moment)));
    }

    protected function fakeStorage(): void
    {
        Storage::fake(config('reference_data.storage_disk'));
    }

    /** A pdftotext that returns the synthetic guidance text, so no poppler binary is needed. */
    protected function fakePdfText(): void
    {
        $layout = $this->fixtureText('ifra-guidance-layout-synthetic.txt');
        $raw = $this->fixtureText('ifra-guidance-raw-synthetic.txt');

        $this->app->instance(PdfTextExtractor::class, new class($layout, $raw) extends PdfTextExtractor
        {
            public function __construct(private string $layout, private string $raw) {}

            public function isAvailable(): bool
            {
                return true;
            }

            public function extract(string $pdfPath): ?array
            {
                return ['layout' => $this->layout, 'raw' => $this->raw];
            }
        });
    }

    /** A stand-in for the guidance PDF: the importer only hashes it, the fake extractor supplies its text. */
    protected function syntheticPdf(string $content = 'SYNTHETIC TEST FIXTURE pdf one'): string
    {
        $path = tempnam(sys_get_temp_dir(), 'guidance-fixture').'.pdf';
        file_put_contents($path, "%PDF-1.4\n{$content}\n");

        return $path;
    }
}
