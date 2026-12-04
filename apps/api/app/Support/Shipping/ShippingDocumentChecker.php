<?php

namespace App\Support\Shipping;

use App\Enums\Coa\CoaReadingConfidence;
use App\Enums\Landed\ChargeType;
use App\Enums\Shipping\ShippingFieldIssue;
use App\Support\Assistant\NumberGuard;
use App\Support\Coa\CoaDocumentText;
use App\Support\Currencies;
use App\Support\Documents\PrintedNumberReader;

/**
 * The deterministic checks on what the model read from a shipping document (P-12). The model only reads: here, in code, a value is accepted or
 * emptied and every finding is recorded as an issue. Nothing is computed and nothing is guessed:
 *   - a field with no quote, with a quote that is not in the document, or with a value that is not in its own quote, has no value;
 *   - a number must be one plain number that is in the document text (when the text is known);
 *   - a unit, a currency and a charge type must be ones the shipment tables store; a date must be a real YYYY-MM-DD date;
 *   - a reading the model marked low is not a value.
 * Every field with no value is listed in `missing` with the reason: never a zero, never a default.
 */
final class ShippingDocumentChecker
{
    private const KIND_TEXT = 'text';

    private const KIND_NUMBER = 'number';

    private const KINDS = [
        'reference' => self::KIND_TEXT, 'supplierName' => self::KIND_TEXT, 'shipmentDate' => 'date', 'currency' => 'currency',
        'material' => self::KIND_TEXT, 'quantity' => self::KIND_NUMBER, 'unit' => 'unit', 'unitPrice' => self::KIND_NUMBER, 'packages' => self::KIND_NUMBER,
        'type' => 'charge_type', 'amount' => self::KIND_NUMBER,
    ];

    /** Fields a document may simply not have (a package count): not read is not a gap there, but a value that was read and removed still is. */
    private const OPTIONAL = ['packages'];

    public function __construct(
        private readonly NumberGuard $guard,
        private readonly PrintedNumberReader $numbers,
    ) {}

    /**
     * @param  array{documentKind: string, header: array<string, mixed>, lines: list<array<string, mixed>>, charges: list<array<string, mixed>>}  $answer
     * @return array{draft: array{header: array<string, array<string, mixed>>, lines: list<array<string, array<string, mixed>>>, charges: list<array<string, array<string, mixed>>>}, missing: list<array{property: string, reason: string}>}
     */
    public function check(array $answer, CoaDocumentText $document): array
    {
        $header = [];
        foreach (ShippingDocumentSchema::HEADER_FIELDS as $name) {
            $header[$name] = $this->field($name, $answer['header'][$name] ?? null, $document);
        }
        $lines = array_map(fn (array $row): array => $this->row(ShippingDocumentSchema::LINE_FIELDS, $row, $document), $answer['lines']);
        $charges = array_map(fn (array $row): array => $this->row(ShippingDocumentSchema::CHARGE_FIELDS, $row, $document), $answer['charges']);

        $missing = $this->missing('header', $header);
        foreach ($lines as $index => $line) {
            $missing = [...$missing, ...$this->missing('lines.'.($index + 1), $line)];
        }
        foreach ($charges as $index => $charge) {
            $missing = [...$missing, ...$this->missing('charges.'.($index + 1), $charge)];
        }
        if ($lines === []) {
            $missing[] = ['property' => 'lines', 'reason' => 'ship_docs.no_lines'];
        }

        return ['draft' => ['header' => $header, 'lines' => $lines, 'charges' => $charges], 'missing' => $missing];
    }

    /**
     * @param  list<string>  $names
     * @param  array<string, mixed>  $row
     * @return array<string, array<string, mixed>>
     */
    private function row(array $names, array $row, CoaDocumentText $document): array
    {
        $checked = [];
        foreach ($names as $name) {
            $checked[$name] = $this->field($name, $row[$name] ?? null, $document);
        }

        return $checked;
    }

    /**
     * @return array{value: string|null, asPrinted: string|null, quote: string|null, page: int|null, readingConfidence: string, issues: list<string>}
     */
    private function field(string $name, mixed $raw, CoaDocumentText $document): array
    {
        $raw = is_array($raw) ? $raw : [];
        $printed = $this->text($raw['value'] ?? null);
        $quote = $this->text($raw['quote'] ?? null);
        $confidence = CoaReadingConfidence::tryFrom((string) ($raw['readingConfidence'] ?? '')) ?? CoaReadingConfidence::Low;
        $issues = [];
        $value = null;

        if ($printed === null) {
            $issues[] = ShippingFieldIssue::NotRead;
        } elseif ($quote === null) {
            $issues[] = ShippingFieldIssue::NoQuote;
        } elseif ($document->checked() && ! $document->contains($quote)) {
            $issues[] = ShippingFieldIssue::QuoteNotInDocument;
            $confidence = CoaReadingConfidence::Low;
        } elseif ($confidence === CoaReadingConfidence::Low) {
            $issues[] = ShippingFieldIssue::LowConfidence;
        } else {
            [$value, $problem] = $this->validate(self::KINDS[$name], $printed, $quote, $document);
            if ($problem !== null) {
                $issues[] = $problem;
            }
        }

        if ($value !== null && ! $document->checked()) {
            $issues[] = ShippingFieldIssue::Unverifiable;
        }

        return [
            'value' => $value,
            'asPrinted' => $printed,
            'quote' => $quote,
            'page' => is_int($raw['page'] ?? null) && $raw['page'] > 0 ? $raw['page'] : null,
            'readingConfidence' => $confidence->value,
            'issues' => array_map(fn (ShippingFieldIssue $issue): string => $issue->value, $issues),
        ];
    }

    /** @return array{0: string|null, 1: ShippingFieldIssue|null} The accepted value, or null with the issue. */
    private function validate(string $kind, string $printed, string $quote, CoaDocumentText $document): array
    {
        $inQuote = CoaDocumentText::of($quote, $this->guard);

        return match ($kind) {
            self::KIND_TEXT => ! $inQuote->contains($printed) ? [null, ShippingFieldIssue::ValueNotInQuote]
                : ($document->checked() && ! $document->contains($printed) ? [null, ShippingFieldIssue::NotInDocument] : [$printed, null]),
            self::KIND_NUMBER => $this->number($printed, $inQuote, $document),
            'date' => preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $printed, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? [$printed, null] : [null, ShippingFieldIssue::BadDate],
            'currency' => Currencies::isSupported(strtoupper($printed)) ? [strtoupper($printed), null] : [null, ShippingFieldIssue::UnsupportedCurrency],
            'unit' => ($unit = ((array) config('shipping_documents.unit_aliases'))[mb_strtolower(str_replace(' ', '', $printed))] ?? null) !== null ? [$unit, null] : [null, ShippingFieldIssue::UnsupportedUnit],
            default => ($type = ChargeType::tryFrom(strtolower($printed))) !== null ? [$type->value, null] : [null, ShippingFieldIssue::UnsupportedChargeType],
        };
    }

    /** @return array{0: string|null, 1: ShippingFieldIssue|null} */
    private function number(string $printed, CoaDocumentText $inQuote, CoaDocumentText $document): array
    {
        $read = $this->numbers->read($printed, $document);
        if ($read['problem'] !== null) {
            return [null, $read['problem'] === PrintedNumberReader::NOT_IN_DOCUMENT ? ShippingFieldIssue::NotInDocument : ShippingFieldIssue::NotNumeric];
        }

        // The figure must be in the very line the model quotes for it.
        return $this->numbers->read($printed, $inQuote)['value'] === null ? [null, ShippingFieldIssue::ValueNotInQuote] : [$read['value'], null];
    }

    /**
     * @param  array<string, array<string, mixed>>  $fields
     * @return list<array{property: string, reason: string}>
     */
    private function missing(string $prefix, array $fields): array
    {
        $missing = [];
        foreach ($fields as $name => $field) {
            if ($field['value'] === null && ! (in_array($name, self::OPTIONAL, true) && ($field['issues'][0] ?? null) === ShippingFieldIssue::NotRead->value)) {
                $missing[] = ['property' => "{$prefix}.{$name}", 'reason' => 'ship_docs.issue.'.($field['issues'][0] ?? ShippingFieldIssue::NotRead->value)];
            }
        }

        return $missing;
    }

    private function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : mb_substr($value, 0, 300);
    }
}
