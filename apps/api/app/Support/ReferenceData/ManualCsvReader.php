<?php

namespace App\Support\ReferenceData;

use App\Exceptions\Domain\ReferenceDataFormatException;

/**
 * Reads the CSV a person fills in while typing values out of a standard's table (the extraction templates of E-02 and E-05): UTF-8 with or without
 * a BOM, comma, semicolon or tab separated, columns found by header name. An empty cell is null; a row with no cell filled is skipped.
 */
final class ManualCsvReader
{
    /**
     * @param  list<string>  $required  Header names that must exist.
     * @return list<array{line: int, cells: array<string, string|null>}> The data rows keyed by lowercased header; `line` is the file's line number.
     *
     * @throws ReferenceDataFormatException
     */
    public function read(string $csv, string $fileName, array $required): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;
        $firstLine = strtok($csv, "\n") ?: '';
        $delimiter = collect([',', ';', "\t"])->sortByDesc(fn (string $candidate): int => substr_count($firstLine, $candidate))->first();

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $csv);
        rewind($stream);
        $header = null;
        $rows = [];
        $line = 0;

        while (($record = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
            $line++;

            if ($header === null) {
                $header = array_map(fn (?string $cell): string => mb_strtolower(trim((string) $cell)), $record);

                continue;
            }

            $cells = [];
            foreach ($header as $index => $name) {
                $value = trim(str_replace("\r\n", "\n", (string) ($record[$index] ?? '')));
                $cells[$name] = $value === '' ? null : $value;
            }

            if (array_filter($cells, fn (?string $cell): bool => $cell !== null) !== []) {
                $rows[] = ['line' => $line, 'cells' => $cells];
            }
        }

        fclose($stream);

        foreach ($required as $name) {
            if ($header === null || ! in_array($name, $header, true)) {
                throw ReferenceDataFormatException::missingHeader($fileName, $name);
            }
        }

        if ($rows === []) {
            throw ReferenceDataFormatException::noRows($fileName);
        }

        return $rows;
    }
}
