<?php

namespace App\Support\ReferenceData;

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/** Reads a PDF as text through poppler's `pdftotext`, once in layout mode (columns kept) and once in raw mode (reading order). */
class PdfTextExtractor
{
    public function isAvailable(): bool
    {
        return (new ExecutableFinder)->find((string) config('reference_data.ifra.pdftotext_binary')) !== null;
    }

    /** @return array{layout: string, raw: string}|null Null when `pdftotext` is not installed or fails. */
    public function extract(string $pdfPath): ?array
    {
        if (! $this->isAvailable()) {
            return null;
        }

        $binary = (string) config('reference_data.ifra.pdftotext_binary');
        $texts = [];

        foreach (['layout' => '-layout', 'raw' => '-raw'] as $mode => $flag) {
            $process = new Process([$binary, $flag, $pdfPath, '-']);
            $process->setTimeout(120);
            $process->run();

            if (! $process->isSuccessful()) {
                return null;
            }

            $texts[$mode] = $process->getOutput();
        }

        return $texts;
    }
}
