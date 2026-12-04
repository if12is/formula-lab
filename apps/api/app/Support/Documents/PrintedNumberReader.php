<?php

namespace App\Support\Documents;

use App\Support\Assistant\NumberGuard;
use App\Support\Coa\CoaDocumentText;

/**
 * One number as a document printed it, checked in code (shared by the COA and the shipping-document readings): one plain number, in the
 * document text when that is known, with its own digits kept ("2.50" stays "2.50": the precision is the document's).
 */
final class PrintedNumberReader
{
    public const NOT_NUMERIC = 'not_numeric';

    public const NOT_IN_DOCUMENT = 'not_in_document';

    private const NUMBER_ONLY = '/^\s*(-?)(\d+(?:[.,]\d+)*)\s*$/u';

    public function __construct(private readonly NumberGuard $guard) {}

    /**
     * @return array{value: string|null, problem: string|null} The plain decimal text, or null with why it cannot be trusted.
     */
    public function read(?string $printed, CoaDocumentText $document): array
    {
        if ($printed === null) {
            return ['value' => null, 'problem' => null];
        }

        if (preg_match(self::NUMBER_ONLY, $this->guard->normalize($printed), $match) !== 1) {
            return ['value' => null, 'problem' => self::NOT_NUMERIC];
        }

        $candidates = $this->guard->candidatesOf($match[2]);
        // "1,234" is a thousands mark or a decimal comma: two readings are no reading.
        if (count($candidates) !== 1) {
            return ['value' => null, 'problem' => self::NOT_NUMERIC];
        }

        if ($document->checked() && ! $document->hasNumber($candidates[0])) {
            return ['value' => null, 'problem' => self::NOT_IN_DOCUMENT];
        }

        return ['value' => $match[1].$this->asPrinted($match[2], $candidates[0]), 'problem' => null];
    }

    /** The token with its separators read the one way the canonical number says, and its trailing zeros kept ("1,2610" -> "1.2610"). */
    private function asPrinted(string $token, string $canonical): string
    {
        foreach ([str_replace(',', '', $token), str_replace(',', '.', $token)] as $plain) {
            if ($this->guard->candidatesOf($plain) === [$canonical]) {
                return $plain;
            }
        }

        return $canonical;
    }
}
