<?php

namespace App\Exceptions\Domain;

/** Thrown when the assistant eval set, its transcripts or the way it is run is not usable (P-09). */
class AssistantEvalException extends BusinessRuleViolationException
{
    public static function fileMissing(string $path): self
    {
        return new self(__('exceptions.assistant_eval_file_missing', ['path' => $path]));
    }

    public static function invalidFile(string $path): self
    {
        return new self(__('exceptions.assistant_eval_invalid_file', ['path' => $path]));
    }

    public static function invalidCase(string $id, string $detail): self
    {
        return new self(__('exceptions.assistant_eval_invalid_case', ['case' => $id, 'detail' => $detail]));
    }

    public static function noTranscript(string $id): self
    {
        return new self(__('exceptions.assistant_eval_no_transcript', ['case' => $id]));
    }

    public static function liveNeedsKey(): self
    {
        return new self(__('exceptions.assistant_eval_live_needs_key'));
    }

    public static function unknownMode(string $mode): self
    {
        return new self(__('exceptions.assistant_eval_unknown_mode', ['mode' => $mode]));
    }
}
