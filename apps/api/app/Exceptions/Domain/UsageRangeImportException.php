<?php

namespace App\Exceptions\Domain;

/** Thrown when the CPDat download is not in the shape the importer reads, so nothing is imported from it. */
class UsageRangeImportException extends BusinessRuleViolationException
{
    public static function notAnArchive(string $file): self
    {
        return new self(__('usage_ranges.exceptions.not_an_archive', ['file' => $file]));
    }

    public static function missingPart(string $file, string $part): self
    {
        return new self(__('usage_ranges.exceptions.missing_part', ['file' => $file, 'part' => $part]));
    }

    public static function missingColumn(string $file, string $column): self
    {
        return new self(__('usage_ranges.exceptions.missing_column', ['file' => $file, 'column' => $column]));
    }

    public static function noRecords(string $file): self
    {
        return new self(__('usage_ranges.exceptions.no_records', ['file' => $file]));
    }

    public static function downloadFailed(string $url, string $reason): self
    {
        return new self(__('usage_ranges.exceptions.download_failed', ['url' => $url, 'reason' => $reason]));
    }

    public static function statisticRefused(string $group, string $reason): self
    {
        return new self(__('usage_ranges.exceptions.statistic_refused', ['group' => $group, 'reason' => $reason]));
    }
}
