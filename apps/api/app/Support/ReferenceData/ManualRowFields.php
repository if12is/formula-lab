<?php

namespace App\Support\ReferenceData;

use App\Enums\ReferenceData\ReviewStatus;
use Carbon\CarbonImmutable;

/** The source and review columns every hand-extracted row carries, read the same way for every manual dataset. */
final class ManualRowFields
{
    public const REQUIRED = ['source_url', 'source_page', 'retrieved_on'];

    /**
     * @param  array<string, string|null>  $cells
     * @param  list<string>  $problems  Filled with what is wrong with this row (prefixed with its line).
     * @return array{source_url: string|null, source_page: string|null, retrieved_at: string|null, document_version: string|null, extracted_by: string|null, reviewed_by: string|null, reviewed_on: string|null, review_status: string}
     */
    public static function read(array $cells, int $line, array &$problems): array
    {
        foreach (['source_url', 'source_page', 'retrieved_on'] as $required) {
            if (($cells[$required] ?? null) === null) {
                $problems[] = "line {$line}: {$required} is empty (every value needs its source address, page and the day it was read)";
            }
        }

        $retrieved = self::date($cells['retrieved_on'] ?? null, "line {$line}: retrieved_on", $problems);
        $reviewedOn = self::date($cells['reviewed_on'] ?? null, "line {$line}: reviewed_on", $problems);
        $reviewedBy = $cells['reviewed_by'] ?? null;

        return [
            'source_url' => $cells['source_url'] ?? null,
            'source_page' => $cells['source_page'] ?? null,
            'retrieved_at' => $retrieved,
            'document_version' => $cells['document_version'] ?? null,
            'extracted_by' => $cells['extracted_by'] ?? null,
            'reviewed_by' => $reviewedBy,
            'reviewed_on' => $reviewedBy === null ? null : $reviewedOn,
            'review_status' => ($reviewedBy === null ? ReviewStatus::NeedsReview : ReviewStatus::Reviewed)->value,
        ];
    }

    /** @param  list<string>  $problems */
    private static function date(?string $text, string $label, array &$problems): ?string
    {
        if ($text === null) {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) !== 1 || CarbonImmutable::createFromFormat('Y-m-d', $text)?->format('Y-m-d') !== $text) {
            $problems[] = "{$label} is not a date written YYYY-MM-DD";

            return null;
        }

        return $text;
    }
}
