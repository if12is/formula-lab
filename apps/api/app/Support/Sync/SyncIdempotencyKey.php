<?php

namespace App\Support\Sync;

use App\Support\CanonicalJson;

/**
 * The idempotency key of an outbox entry, recomputed on the server (the twin of idempotencyKey() in apps/desktop/src/sync/outbox.ts):
 * SHA-256 of the canonical JSON of {device, table, record, op, base, payload}, integers written as strings. The server checks the key a device
 * sends against its own computation, so one key can never stand for two different changes. A golden vector is asserted on both sides.
 */
final class SyncIdempotencyKey
{
    /** @param  array<string, mixed>|null  $payload */
    public static function of(string $device, string $table, string $recordId, string $op, ?string $baseVersion, ?array $payload): string
    {
        $normal = $payload === null ? null : array_map(fn (mixed $value): mixed => is_int($value) ? (string) $value : $value, $payload);

        return CanonicalJson::hash(['device' => $device, 'table' => $table, 'record' => $recordId, 'op' => $op, 'base' => $baseVersion, 'payload' => $normal]);
    }
}
