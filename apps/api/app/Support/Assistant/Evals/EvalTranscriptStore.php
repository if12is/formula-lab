<?php

namespace App\Support\Assistant\Evals;

use App\Exceptions\Domain\AssistantEvalException;

/** Reads and writes the recorded transcripts of an eval run (JSON). The header says where they came from and which cases file they answer. */
final class EvalTranscriptStore
{
    /**
     * @return array{meta: array<string, mixed>, transcripts: array<string, EvalTranscript>} Transcripts by case id.
     *
     * @throws AssistantEvalException When the file is missing or not the expected shape.
     */
    public function read(string $path): array
    {
        if (! is_file($path)) {
            throw AssistantEvalException::fileMissing($path);
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (! is_array($data) || ! is_array($data['meta'] ?? null) || ! is_array($data['transcripts'] ?? null)) {
            throw AssistantEvalException::invalidFile($path);
        }

        $transcripts = [];
        foreach ($data['transcripts'] as $row) {
            $transcript = EvalTranscript::fromArray((array) $row);
            $transcripts[$transcript->caseId] = $transcript;
        }

        return ['meta' => $data['meta'], 'transcripts' => $transcripts];
    }

    /** @param  list<EvalTranscript>  $transcripts */
    public function write(string $path, string $source, string $casesSha, array $transcripts): void
    {
        $directory = dirname($path);
        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        file_put_contents($path, json_encode([
            'meta' => ['source' => $source, 'casesSha256' => $casesSha],
            'transcripts' => array_map(fn (EvalTranscript $transcript): array => $transcript->toArray(), $transcripts),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION)."\n");
    }
}
