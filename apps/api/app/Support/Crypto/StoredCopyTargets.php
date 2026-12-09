<?php

namespace App\Support\Crypto;

/**
 * The stored copies of a formulation that are encrypted at rest by the tenant's key (U-02 follow-up, OWNER-DECISIONS 23), next to formula_lines.
 * One row per column: where the tenant of a row comes from (SQL: a join, and the expression that yields the tenant id) and whether the column is jsonb or text.
 * The models carry the matching casts (EncryptedJson / EncryptedComposition::TEXT); this list drives the one-off rewrite of rows saved before.
 *
 * Not in this list yet (numeric columns that would need a type change and SQL that reads them): process-step temperature/speed/duration, lab trial batch size and
 * measurement values, production_batch_lines, production_batch_checks and production_batch_cost_snapshots. See HUMAN-TODO U-02.
 */
final class StoredCopyTargets
{
    public const JSON = 'json';

    public const TEXT = 'text';

    /** @return list<array{table: string, column: string, kind: string, join: string, tenant: string}> */
    public static function all(): array
    {
        return [
            self::own('production_orders', 'snapshot', self::JSON),
            self::own('production_batches', 'snapshot', self::JSON),
            self::own('formula_cost_approvals', 'material_prices', self::JSON),
            self::own('formula_publications', 'details', self::JSON),
            self::own('formula_publications', 'decision', self::JSON),
            ['table' => 'sanad_outbox', 'column' => 'payload', 'kind' => self::JSON, 'join' => 'join sanad_devices p on p.id = t.device_id', 'tenant' => 'p.tenant_id'],
            self::own('lab_trials', 'notes', self::TEXT),
            ['table' => 'lab_measurements', 'column' => 'note', 'kind' => self::TEXT, 'join' => 'join lab_trials p on p.id = t.lab_trial_id', 'tenant' => 'p.tenant_id'],
            ['table' => 'formula_process_steps', 'column' => 'note', 'kind' => self::TEXT, 'join' => 'join formula_versions p on p.id = t.formula_version_id join formulas f on f.id = p.formula_id', 'tenant' => 'f.tenant_id'],
        ];
    }

    /** @return array{table: string, column: string, kind: string, join: string, tenant: string} */
    private static function own(string $table, string $column, string $kind): array
    {
        return ['table' => $table, 'column' => $column, 'kind' => $kind, 'join' => '', 'tenant' => 't.tenant_id'];
    }
}
