<?php

namespace App\Support\StartingPoints;

/** The one writer of the starting points data file: replaces the CPDat-derived entries (ids starting "cpdat-") and leaves every hand-recorded entry as it is. */
final class StartingPointsFile
{
    public const CPDAT_PREFIX = 'cpdat-';

    public function __construct(private StartingPointsData $data) {}

    /**
     * @param  array<string, string>  $source
     * @param  list<array<string, mixed>>  $ranges
     */
    public function replaceCpdat(array $source, array $ranges): void
    {
        $document = $this->data->document();
        $document['ranges'] = array_values(array_filter($document['ranges'], fn (array $range): bool => ! str_starts_with($range['id'], self::CPDAT_PREFIX)));
        $document['sources'] = array_values(array_filter($document['sources'], fn (array $existing): bool => $existing['id'] !== $source['id']));
        $document['sources'][] = $source;
        array_push($document['ranges'], ...$ranges);

        $json = (string) json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        // PHP indents with four spaces; the data file uses two.
        $json = (string) preg_replace_callback('/^ +/m', fn (array $match): string => str_repeat(' ', intdiv(strlen($match[0]), 2)), $json);

        file_put_contents((string) config('starting_points.data_path'), $json."\n");
    }
}
