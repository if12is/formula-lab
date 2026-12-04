<?php

namespace App\Actions\Shipping;

use App\Exceptions\Domain\AssistantException;
use App\Exceptions\Domain\ShippingDocumentException;
use App\Integrations\Anthropic\MessagesClient;
use App\Support\Assistant\AssistantPayload;
use App\Support\Assistant\TurnUsage;
use App\Support\Shipping\ShippingDocumentAnswerParser;
use App\Support\Shipping\ShippingDocumentSchema;
use Illuminate\Support\Facades\Storage;

/**
 * Sends one invoice or bill of lading (a PDF or an image) to the model with the forced `report_shipping_document` tool (the same pipeline and
 * payload rules as the COA reading) and reads the structured answer. The model is told to leave a field null when it cannot read it and to quote
 * the line of every value; what it returns is checked afterwards in code, never trusted as is.
 */
final class RunShippingDocumentExtractionAction
{
    public function __construct(
        private readonly MessagesClient $client,
        private readonly ShippingDocumentAnswerParser $parser,
    ) {}

    /**
     * @return array{documentKind: string, header: array<string, mixed>, lines: list<array<string, mixed>>, charges: list<array<string, mixed>>}
     *
     * @throws AssistantException When the provider fails.
     * @throws ShippingDocumentException When the file cannot be read or the answer is not the structure that was asked for.
     */
    public function __invoke(string $path, string $mime, TurnUsage $usage): array
    {
        $disk = Storage::disk((string) config('shipping_documents.disk'));
        if (! $disk->exists($path)) {
            throw ShippingDocumentException::fileMissing();
        }

        $response = $this->client->create([
            'model' => (string) config('assistant.model'),
            'max_tokens' => (int) config('shipping_documents.max_output_tokens'),
            ...AssistantPayload::sampling(),
            'system' => AssistantPayload::system(ShippingDocumentSchema::system()),
            'tools' => AssistantPayload::tools([ShippingDocumentSchema::definition()]),
            'tool_choice' => ['type' => 'tool', 'name' => ShippingDocumentSchema::TOOL],
            'messages' => [[
                'role' => 'user',
                'content' => [
                    [
                        'type' => $mime === 'application/pdf' ? 'document' : 'image',
                        'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => base64_encode((string) $disk->get($path))],
                    ],
                    ['type' => 'text', 'text' => (string) __('ship_docs.prompt.request', [], ShippingDocumentSchema::LOCALE)],
                ],
            ]],
        ]);

        $usage->apiCalls++;
        $usage->inputTokens += $response->inputTokens;
        $usage->outputTokens += $response->outputTokens;
        $usage->cacheCreationInputTokens += $response->cacheCreationInputTokens;
        $usage->cacheReadInputTokens += $response->cacheReadInputTokens;

        return $this->parser->parse($response);
    }
}
