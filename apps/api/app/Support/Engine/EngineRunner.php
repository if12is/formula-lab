<?php

namespace App\Support\Engine;

use App\Exceptions\Domain\EngineException;
use Illuminate\Process\Exceptions\ProcessTimedOutException as LaravelProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use JsonException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;

/**
 * Runs one of the engine's TypeScript scripts (config/engine.php `scripts`) in a Node process: the input is encoded
 * as JSON on stdin and the answer is decoded from JSON on stdout. Every way it can go wrong is a domain exception
 * with a translated message (a timeout, a non-zero exit, output that is not JSON), so callers never see a raw
 * process error. Reusable by every later task that needs the engine on the server.
 *
 *   $answer = app(EngineRunner::class)->run('validate-rule-set', ['ruleSet' => $assembled]);
 */
final class EngineRunner
{
    /** Longest stretch of a script's error output that is kept in the exception message. */
    private const DETAIL_LIMIT = 300;

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws EngineException When the script is unknown, times out, exits with an error or answers with something that is not a JSON object.
     */
    public function run(string $script, array $input): array
    {
        $decoded = $this->decode($script, $this->execute($script, $this->encode($script, $input)));

        if (! is_array($decoded)) {
            throw EngineException::invalidOutput($script);
        }

        return $decoded;
    }

    /**
     * The NDJSON form for scripts that answer many small questions in one run (one JSON object per line in, one per line out, same order). The
     * caller sends a bounded batch per call, so a large import never holds everything in one process.
     *
     * @param  iterable<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     *
     * @throws EngineException When the script is unknown, times out, exits with an error, or does not answer one JSON object per line.
     */
    public function runLines(string $script, iterable $lines): array
    {
        $encoded = [];

        foreach ($lines as $line) {
            $encoded[] = $this->encode($script, $line);
        }

        if ($encoded === []) {
            return [];
        }

        $answers = [];

        foreach (explode("\n", trim($this->execute($script, implode("\n", $encoded)."\n"))) as $answer) {
            $decoded = $this->decode($script, $answer);

            if (! is_array($decoded)) {
                throw EngineException::invalidOutput($script);
            }

            $answers[] = $decoded;
        }

        if (count($answers) !== count($encoded)) {
            throw EngineException::invalidOutput($script);
        }

        return $answers;
    }

    /** @param  array<string, mixed>  $input */
    private function encode(string $script, array $input): string
    {
        try {
            return json_encode($input, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        } catch (JsonException) {
            throw EngineException::invalidInput($script);
        }
    }

    private function decode(string $script, string $json): mixed
    {
        try {
            return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw EngineException::invalidOutput($script);
        }
    }

    /** Runs the script with `$stdin` on its standard input and returns its standard output. */
    private function execute(string $script, string $stdin): string
    {
        $path = config("engine.scripts.{$script}");

        if (! is_string($path)) {
            throw EngineException::unknownScript($script);
        }

        $timeout = (int) config('engine.timeout');

        try {
            $result = Process::path((string) config('engine.package_path'))
                ->timeout($timeout)
                ->input($stdin)
                ->run([(string) config('engine.node_binary'), ...config('engine.node_flags'), $path]);
        } catch (LaravelProcessTimedOutException|ProcessTimedOutException) {
            throw EngineException::timeout($script, $timeout);
        }

        if ($result->failed()) {
            throw EngineException::failed($script, (int) $result->exitCode(), mb_substr(trim($result->errorOutput()), 0, self::DETAIL_LIMIT));
        }

        return $result->output();
    }
}
