<?php

namespace App\Support\Sync;

use App\Enums\FieldGroup;
use App\Models\User;
use App\Services\Security\FieldVisibilityService;

/**
 * U-07 for the conflicts screen: which columns of which mirrored table the signed-in role is not sent (config sync.hidden_columns, per field group,
 * decided by FieldVisibilityService). A row is redacted before it leaves the server, and a person who cannot see a conflict's values may not decide it.
 */
final class SyncFieldGuard
{
    public function __construct(private readonly FieldVisibilityService $visibility) {}

    /** @return array<string, list<string>> table => hidden columns */
    public function hiddenColumns(?User $user): array
    {
        $hidden = [];
        foreach ((array) config('sync.hidden_columns') as $group => $tables) {
            $field = FieldGroup::tryFrom((string) $group);
            if ($field === null || $this->visibility->allows($user, $field)) {
                continue;
            }
            foreach ((array) $tables as $table => $columns) {
                $hidden[$table] = [...($hidden[$table] ?? []), ...$columns];
            }
        }

        return $hidden;
    }

    /**
     * @param  array<string, mixed>|null  $row
     * @param  array<string, list<string>>  $hidden
     * @return array<string, mixed>|null
     */
    public function redact(string $table, ?array $row, array $hidden): ?array
    {
        if ($row === null) {
            return null;
        }
        foreach ($hidden[$table] ?? [] as $column) {
            if (array_key_exists($column, $row)) {
                $row[$column] = null;
            }
        }

        return $row;
    }

    /**
     * True when any record of the conflict has a column this role may not see.
     *
     * @param  list<array<string, mixed>>  $localEntries
     */
    public function touchesHidden(array $localEntries, ?User $user): bool
    {
        return $this->touchesHiddenIn($localEntries, $this->hiddenColumns($user));
    }

    /**
     * @param  list<array<string, mixed>>  $localEntries
     * @param  array<string, list<string>>  $hidden
     */
    public function touchesHiddenIn(array $localEntries, array $hidden): bool
    {
        return collect($localEntries)->contains(fn (array $entry): bool => isset($hidden[$entry['table']]));
    }
}
