<?php

namespace App\Support\DTOs;

/**
 * What a parser read out of one reference file: the rows (each with its identity key, its fields and a hash of the fields), the document's own
 * version text and the gaps it noticed (things the file does not say, or says in a form no number is read from).
 */
final readonly class ReferenceFileParse
{
    /**
     * @param  list<array{key: string, label: string, hash: string, fields: array<string, mixed>}>  $rows
     * @param  array<string, mixed>  $gaps  Counts and short lists by gap code.
     */
    public function __construct(
        public ?string $documentVersion,
        public array $rows,
        public array $gaps,
    ) {}

    /** @return array{document_version: string|null, rows: int, gaps: array<string, mixed>} */
    public function toArray(): array
    {
        return ['document_version' => $this->documentVersion, 'rows' => count($this->rows), 'gaps' => $this->gaps];
    }
}
