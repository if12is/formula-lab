<?php

namespace App\Support\ReferenceData;

/** Which fields of an imported row differ from what is stored, for the import report (long text is cut short there; the table keeps it whole). */
final class ReferenceDiff
{
    private const SHOWN_LENGTH = 200;

    /**
     * @param  array<string, mixed>  $stored
     * @param  array<string, mixed>  $incoming
     * @param  list<string>  $fields
     * @return array<string, array{old: string|null, new: string|null}>
     */
    public static function changes(array $stored, array $incoming, array $fields): array
    {
        $changes = [];

        foreach ($fields as $field) {
            $old = self::text($stored[$field] ?? null);
            $new = self::text($incoming[$field] ?? null);

            if ($old !== $new) {
                $changes[$field] = ['old' => self::cut($old), 'new' => self::cut($new)];
            }
        }

        return $changes;
    }

    private static function text(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_array($value)) {
            // Postgres keeps a jsonb object's keys in its own order: compare the content, not the order the keys came back in.
            return json_encode(self::sorted($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        }

        return $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : (string) $value;
    }

    /** @param  array<array-key, mixed>  $value */
    private static function sorted(array $value): array
    {
        foreach ($value as $key => $member) {
            if (is_array($member)) {
                $value[$key] = self::sorted($member);
            }
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    private static function cut(?string $text): ?string
    {
        return $text !== null && mb_strlen($text) > self::SHOWN_LENGTH ? mb_substr($text, 0, self::SHOWN_LENGTH).'…' : $text;
    }
}
