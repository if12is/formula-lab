<?php

namespace App\Support\Sanad;

use App\Enums\Sanad\SanadEntity;

/** A row of a Sanad read feed (contract 4.1) as a pushed item (contract section 2), so a pulled and a pushed row end the same way. */
final class SanadFeedRow
{
    /**
     * Null when the row cannot be identified (no uuid, or a tombstone / row with no timestamp).
     *
     * @param  array<string, mixed>  $row
     * @return array{entity: string, uuid: string, op: string, updated_at: string, payload: array<string, mixed>}|null
     */
    public static function toChangeItem(SanadEntity $entity, array $row): ?array
    {
        $uuid = $row['uuid'] ?? null;
        if (! is_string($uuid)) {
            return null;
        }

        if (($row['deleted'] ?? false) === true) {
            $deletedAt = $row['deleted_at'] ?? null;

            return is_string($deletedAt)
                ? ['entity' => $entity->value, 'uuid' => $uuid, 'op' => 'delete', 'updated_at' => $deletedAt, 'payload' => ['deleted_at' => $deletedAt]]
                : null;
        }

        $updatedAt = $row['updated_at'] ?? null;

        return is_string($updatedAt)
            ? ['entity' => $entity->value, 'uuid' => $uuid, 'op' => 'upsert', 'updated_at' => $updatedAt, 'payload' => $row]
            : null;
    }

    /**
     * The newest timestamp a row carries (its update, or its deletion for a tombstone).
     *
     * @param  array<string, mixed>  $row
     */
    public static function stamp(array $row): ?string
    {
        $stamp = ($row['deleted'] ?? false) === true ? ($row['deleted_at'] ?? null) : ($row['updated_at'] ?? null);

        return is_string($stamp) ? $stamp : null;
    }
}
