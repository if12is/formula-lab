<?php

namespace App\Enums\Shipping;

use App\Enums\Concerns\HasOptions;

/**
 * What the deterministic checks found wrong with a field the model read from a shipping document. A blocking issue leaves the value empty
 * (the field is listed in `missing`): the reviewer types it from the original or leaves the row out.
 */
enum ShippingFieldIssue: string
{
    use HasOptions;

    /** The document did not give it (the model returned null). */
    case NotRead = 'not_read';
    /** The model gave a value but no quote of the line it was read from. */
    case NoQuote = 'no_quote';
    /** The quote is not in the document text. */
    case QuoteNotInDocument = 'quote_not_in_document';
    /** The value (a number or a name) is not in the quote the model gave for it. */
    case ValueNotInQuote = 'value_not_in_quote';
    /** The value (a number or a name) is not in the document text. */
    case NotInDocument = 'not_in_document';
    /** The value is not one plain number. */
    case NotNumeric = 'not_numeric';
    /** The value is not a valid date (YYYY-MM-DD). */
    case BadDate = 'bad_date';
    /** The model marked its own reading low: a low reading is never a value. */
    case LowConfidence = 'low_confidence';
    /** The unit is not one a shipment line stores (kg, g, mg). */
    case UnsupportedUnit = 'unsupported_unit';
    /** The currency is not one the app supports. */
    case UnsupportedCurrency = 'unsupported_currency';
    /** The charge type is not one of the shipment's charge types. */
    case UnsupportedChargeType = 'unsupported_charge_type';
    /** The document has no text layer (a scan or an image): the server could not check the reading. */
    case Unverifiable = 'unverifiable';

    public function label(): string
    {
        return __('ship_docs.enums.issue.'.$this->value);
    }

    public function blocking(): bool
    {
        return $this !== self::Unverifiable;
    }
}
