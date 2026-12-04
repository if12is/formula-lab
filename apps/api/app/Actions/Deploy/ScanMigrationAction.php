<?php

namespace App\Actions\Deploy;

use App\Support\DTOs\MigrationScan;

/**
 * Reads one migration file and reports the destructive operations inside its up() method. down() is ignored on purpose (it undoes an add, so it
 * always "drops"), and comments are stripped before matching so a commented-out line is not a finding. The marker is looked for in the whole file.
 * A migration whose up() cannot be located is scanned whole (the safe side). This is a source scan, not a proof: a migration that builds its SQL
 * at runtime from variables can hide an operation, which is why the CD run also takes a backup first and shows `migrate --pretend`.
 */
final class ScanMigrationAction
{
    public function __invoke(string $path): MigrationScan
    {
        $source = (string) file_get_contents($path);
        $name = basename($path, '.php');

        $code = $this->withoutComments($this->upBody($source) ?? $source);

        $operations = [];
        foreach ((array) config('monitoring.deploy.destructive_patterns') as $operation => $pattern) {
            if (preg_match('~'.$pattern.'~i', $code) === 1) {
                $operations[] = (string) $operation;
            }
        }

        $marker = preg_quote((string) config('monitoring.deploy.marker'), '~');
        $hasMarker = preg_match('~(?://|#|\*)\s*'.$marker.'(?<reason>[^\r\n]*)~', $source, $found) === 1;
        $reason = $hasMarker ? trim((string) preg_replace('~^[\s*/:\-—]+|[\s*/]+$~u', '', $found['reason'] ?? '')) : null;

        return new MigrationScan($name, $operations, $hasMarker, $reason);
    }

    /** The text between the braces of `function up(...)`, or null. */
    private function upBody(string $source): ?string
    {
        if (preg_match('~function\s+up\s*\([^)]*\)\s*(?::\s*[\w\\\\?|]+\s*)?\{~', $source, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        $start = $match[0][1] + strlen($match[0][0]);
        $depth = 1;
        $length = strlen($source);
        $quote = null;

        for ($i = $start; $i < $length; $i++) {
            $char = $source[$i];
            $next = $source[$i + 1] ?? '';

            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = null;
                }

                continue;
            }

            if ($char === '/' && $next === '/' || $char === '#') {
                $end = strpos($source, "\n", $i);
                $i = $end === false ? $length : $end;

                continue;
            }
            if ($char === '/' && $next === '*') {
                $end = strpos($source, '*/', $i + 2);
                $i = $end === false ? $length : $end + 1;

                continue;
            }

            if ($char === "'" || $char === '"') {
                $quote = $char;
            } elseif ($char === '{') {
                $depth++;
            } elseif ($char === '}' && --$depth === 0) {
                return substr($source, $start, $i - $start);
            }
        }

        return null;
    }

    private function withoutComments(string $code): string
    {
        $code = (string) preg_replace('~/\*.*?\*/~s', '', $code);

        return (string) preg_replace('~(?m)^\s*(?://|#).*$|(?<=;)\s*//.*$~', '', $code);
    }
}
