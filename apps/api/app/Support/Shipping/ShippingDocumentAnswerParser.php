<?php

namespace App\Support\Shipping;

use App\Enums\Shipping\ShippingDocumentKind;
use App\Exceptions\Domain\ShippingDocumentException;
use App\Integrations\Anthropic\MessageResponse;
use JsonException;

/** Reads the model's reply to a shipping-document request: the forced `report_shipping_document` call, or (a model that wrote it as text) a JSON object. Anything else is unreadable and nothing is stored. */
final class ShippingDocumentAnswerParser
{
    /** @throws ShippingDocumentException When the reply is not the structure that was asked for. */
    public function parse(MessageResponse $response): array
    {
        $input = $this->input($response);

        $header = $input['header'] ?? null;
        $lines = $input['lines'] ?? null;
        $charges = $input['charges'] ?? null;
        if (! is_array($header) || array_is_list($header)
            || ! is_array($lines) || ! array_is_list($lines) || count($lines) > (int) config('shipping_documents.max_lines')
            || ! is_array($charges) || ! array_is_list($charges) || count($charges) > (int) config('shipping_documents.max_charges')) {
            throw ShippingDocumentException::unreadableAnswer();
        }
        foreach ([...$lines, ...$charges] as $row) {
            if (! is_array($row) || array_is_list($row)) {
                throw ShippingDocumentException::unreadableAnswer();
            }
        }

        return [
            'documentKind' => ShippingDocumentKind::tryFrom((string) ($input['documentKind'] ?? ''))?->value ?? ShippingDocumentKind::Other->value,
            'header' => $header,
            'lines' => $lines,
            'charges' => $charges,
        ];
    }

    /** @return array<string, mixed> */
    private function input(MessageResponse $response): array
    {
        foreach ($response->toolUses() as $use) {
            if ($use['name'] === ShippingDocumentSchema::TOOL) {
                return $use['input'];
            }
        }

        // No tool call: the text must be one JSON object (a code fence around it is tolerated).
        $text = trim((string) preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $response->text()));
        try {
            $decoded = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ShippingDocumentException::unreadableAnswer();
        }

        return is_array($decoded) && ! array_is_list($decoded) ? $decoded : throw ShippingDocumentException::unreadableAnswer();
    }
}
