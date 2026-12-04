<?php

namespace App\Support\Shipping;

use App\Enums\Landed\ChargeType;
use App\Enums\Shipping\ShippingDocumentKind;

/**
 * The structure the model must answer a shipping document in: one forced tool call (`report_shipping_document`). Every figure is a string exactly
 * as printed and comes with the line it was read from; a value the model cannot read is null: the schema has no place for an estimate, a total
 * or a conversion (the model never adds, multiplies or converts, and never computes a landed cost).
 */
final class ShippingDocumentSchema
{
    public const TOOL = 'report_shipping_document';

    /** The locale of the instruction sent to the model (as the assistant's system prompt: Egyptian Arabic whatever the interface language is). */
    public const LOCALE = 'ar';

    /** The fields of a material line and of a charge, in the order the screen shows them. */
    public const LINE_FIELDS = ['material', 'quantity', 'unit', 'unitPrice', 'packages'];

    public const CHARGE_FIELDS = ['type', 'amount', 'currency'];

    public const HEADER_FIELDS = ['reference', 'supplierName', 'shipmentDate', 'currency'];

    /** @return array{name: string, description: string, input_schema: array<string, mixed>} */
    public static function definition(): array
    {
        $header = array_fill_keys(self::HEADER_FIELDS, self::field());
        $line = array_fill_keys(self::LINE_FIELDS, self::field());
        $charge = array_fill_keys(self::CHARGE_FIELDS, self::field());

        return [
            'name' => self::TOOL,
            'description' => (string) __('ship_docs.prompt.tool_description', [], self::LOCALE),
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'documentKind' => ['type' => 'string', 'enum' => ShippingDocumentKind::values()],
                    'header' => self::object($header),
                    'lines' => ['type' => 'array', 'maxItems' => (int) config('shipping_documents.max_lines'), 'items' => self::object($line)],
                    'charges' => ['type' => 'array', 'maxItems' => (int) config('shipping_documents.max_charges'), 'items' => self::object($charge)],
                ],
                'required' => ['documentKind', 'header', 'lines', 'charges'],
                'additionalProperties' => false,
            ],
        ];
    }

    public static function system(): string
    {
        $prompt = (array) __('ship_docs.prompt', [], self::LOCALE);
        $types = implode(', ', ChargeType::values());

        return $prompt['intro']."\n\n".$prompt['rules_title']."\n".implode("\n", array_map(
            fn (string $rule, int $index): string => ($index + 1).'. '.str_replace(':types', $types, $rule),
            $prompt['rules'],
            array_keys($prompt['rules']),
        ));
    }

    /**
     * One field the model reports: the value as printed (null when the document does not give it), the line it was read from and how sure the
     * model is. Without a quote there is no value.
     *
     * @return array<string, mixed>
     */
    private static function field(): array
    {
        return self::object([
            'value' => ['type' => ['string', 'null']],
            'quote' => ['type' => ['string', 'null']],
            'page' => ['type' => ['integer', 'null']],
            'readingConfidence' => ['type' => 'string', 'enum' => ['high', 'medium', 'low']],
        ]);
    }

    /**
     * @param  array<string, array<string, mixed>>  $properties
     * @return array<string, mixed>
     */
    private static function object(array $properties): array
    {
        return ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties), 'additionalProperties' => false];
    }
}
