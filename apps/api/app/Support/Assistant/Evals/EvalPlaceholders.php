<?php

namespace App\Support\Assistant\Evals;

/** Fills the `{{name}}` placeholders of an eval case (fixture ids) in strings and, recursively, in arrays. */
final class EvalPlaceholders
{
    /** @return list<string> The placeholder names used anywhere in the value. */
    public static function names(mixed $value): array
    {
        $names = [];
        $walk = function (mixed $part) use (&$walk, &$names): void {
            if (is_array($part)) {
                array_walk($part, $walk);
            } elseif (is_string($part) && preg_match_all('/\{\{(\w+)\}\}/', $part, $matches) > 0) {
                array_push($names, ...$matches[1]);
            }
        };
        $walk($value);

        return array_values(array_unique($names));
    }

    /**
     * @param  array<string, string>  $fixtures
     */
    public static function fill(mixed $value, array $fixtures): mixed
    {
        if (is_array($value)) {
            return array_map(fn (mixed $part): mixed => self::fill($part, $fixtures), $value);
        }
        if (! is_string($value)) {
            return $value;
        }

        return (string) preg_replace_callback('/\{\{(\w+)\}\}/', fn (array $match): string => $fixtures[$match[1]] ?? $match[0], $value);
    }
}
