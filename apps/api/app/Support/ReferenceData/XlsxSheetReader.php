<?php

namespace App\Support\ReferenceData;

use App\Exceptions\Domain\ReferenceDataFormatException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Reads the first worksheet of an .xlsx as text, with no spreadsheet library: the archive's shared strings and sheet XML.
 * A numeric cell is returned as the exact text the file stores; an empty cell is absent.
 */
final class XlsxSheetReader
{
    /**
     * @return list<array<int, string>> One map per row that has any cell: zero-based column index => text.
     *
     * @throws ReferenceDataFormatException
     */
    public function rows(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw ReferenceDataFormatException::notAnArchive(basename($path));
        }

        try {
            $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');

            if ($sheetXml === false) {
                throw ReferenceDataFormatException::missingPart(basename($path), 'xl/worksheets/sheet1.xml');
            }

            $strings = $this->sharedStrings($zip->getFromName('xl/sharedStrings.xml') ?: null);
        } finally {
            $zip->close();
        }

        $sheet = simplexml_load_string($sheetXml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);

        if ($sheet === false || ! isset($sheet->sheetData)) {
            throw ReferenceDataFormatException::missingPart(basename($path), 'sheetData');
        }

        $rows = [];

        foreach ($sheet->sheetData->row as $row) {
            $cells = [];

            foreach ($row->c as $cell) {
                $text = $this->cellText($cell, $strings);

                if ($text !== null && $text !== '') {
                    $cells[self::columnIndex((string) $cell['r'])] = $text;
                }
            }

            if ($cells !== []) {
                $rows[] = $cells;
            }
        }

        return $rows;
    }

    /** "AK12" => 36. */
    public static function columnIndex(string $reference): int
    {
        preg_match('/^[A-Z]+/', strtoupper($reference), $letters);
        $index = 0;

        foreach (str_split($letters[0] ?? 'A') as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }

    /** @return list<string> */
    private function sharedStrings(?string $xml): array
    {
        if ($xml === null) {
            return [];
        }

        $document = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET);
        $strings = [];

        foreach ($document->si ?? [] as $item) {
            $text = '';

            if (isset($item->t)) {
                $text = (string) $item->t;
            } else {
                foreach ($item->r as $run) {
                    $text .= (string) $run->t;
                }
            }

            $strings[] = $text;
        }

        return $strings;
    }

    /** @param  list<string>  $strings */
    private function cellText(SimpleXMLElement $cell, array $strings): ?string
    {
        $type = (string) $cell['t'];

        if ($type === 'inlineStr') {
            return (string) ($cell->is->t ?? '');
        }

        if (! isset($cell->v)) {
            return null;
        }

        $value = (string) $cell->v;

        return $type === 's' ? ($strings[(int) $value] ?? null) : $value;
    }
}
