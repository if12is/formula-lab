<?php

namespace App\Exceptions\Domain;

/** Thrown when a downloaded reference file is not in the shape the importer reads, so nothing is imported from it. */
class ReferenceDataFormatException extends BusinessRuleViolationException
{
    public static function notAnArchive(string $file): self
    {
        return new self(__('reference_data.exceptions.not_an_archive', ['file' => $file]));
    }

    public static function missingPart(string $file, string $part): self
    {
        return new self(__('reference_data.exceptions.missing_part', ['file' => $file, 'part' => $part]));
    }

    public static function missingHeader(string $file, string $header): self
    {
        return new self(__('reference_data.exceptions.missing_header', ['file' => $file, 'header' => $header]));
    }

    public static function noRows(string $file): self
    {
        return new self(__('reference_data.exceptions.no_rows', ['file' => $file]));
    }

    public static function downloadFailed(string $url, string $reason): self
    {
        return new self(__('reference_data.exceptions.download_failed', ['url' => $url, 'reason' => $reason]));
    }

    public static function notAFile(string $path): self
    {
        return new self(__('reference_data.exceptions.not_a_file', ['path' => $path]));
    }

    public static function unexpectedContent(string $url, string $expected): self
    {
        return new self(__('reference_data.exceptions.unexpected_content', ['url' => $url, 'expected' => $expected]));
    }

    public static function textExtractionUnavailable(string $file): self
    {
        return new self(__('reference_data.exceptions.text_extraction_unavailable', ['file' => $file]));
    }

    /** @param  list<string>  $problems */
    public static function invalidRows(string $file, array $problems): self
    {
        $shown = array_slice($problems, 0, 10);

        return new self(__('reference_data.exceptions.invalid_rows', ['file' => $file, 'count' => count($problems), 'problems' => implode('; ', $shown).(count($problems) > count($shown) ? '; ...' : '')]));
    }

    public static function licenceNotRecognised(string $file, string $found, string $expected): self
    {
        return new self(__('reference_data.exceptions.licence_not_recognised', ['file' => $file, 'found' => $found, 'expected' => $expected]));
    }

    public static function manualSourceRequired(string $dataset, string $source, string $command): self
    {
        return new self(__('reference_data.exceptions.manual_source_required', ['dataset' => $dataset, 'source' => $source, 'command' => $command]));
    }
}
