<?php

namespace App\Actions\Crypto;

use App\Enums\Crypto\StoredCopiesDirection;
use App\Exceptions\Domain\CompositionCryptoException;
use App\Services\Crypto\CompositionCipher;
use App\Support\Crypto\StoredCopyTargets;
use App\Support\DTOs\StoredCopiesReport;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Seals (or opens again) the stored copies of a formulation that were saved before they were encrypted (StoredCopyTargets), with the SAME cipher and per-tenant keys as
 * formula_lines. Idempotent (a value already in the wanted form is skipped), and every value is checked in memory before it is written: what a sealed value opens to
 * must equal what was stored. Runs in one transaction; the table's own guards (append-only, closed-record) are paused for the rewrite only, inside that transaction, because
 * the rewrite changes no meaning, only the form of one column. Rows go through the query builder, so no audit row and no updated_at change.
 */
final class RewriteStoredCopiesAction
{
    private const CHUNK = 200;

    public function __construct(private CompositionCipher $cipher) {}

    /**
     * @param  string|null  $tenantId  Only this tenant's rows.
     *
     * @throws CompositionCryptoException When a tenant has no key owner or no master key is configured.
     */
    public function __invoke(StoredCopiesDirection $direction, bool $dryRun = false, ?string $tenantId = null): StoredCopiesReport
    {
        $report = new StoredCopiesReport($dryRun);
        foreach (StoredCopyTargets::all() as $target) {
            $report = $report->merge($this->rewriteColumn($target, $direction, $dryRun, $tenantId));
        }

        return $report;
    }

    /** @param  array{table: string, column: string, kind: string, join: string, tenant: string}  $target */
    private function rewriteColumn(array $target, StoredCopiesDirection $direction, bool $dryRun, ?string $tenantId): StoredCopiesReport
    {
        ['table' => $table, 'column' => $column] = $target;
        $context = CompositionCipher::context($table, $column);
        $report = new StoredCopiesReport($dryRun);

        DB::transaction(function () use ($target, $direction, $dryRun, $tenantId, $table, $column, $context, &$report): void {
            $paused = false;
            $lastId = null;
            while (true) {
                $sql = "select t.id as pk, {$target['tenant']} as tenant_id, t.{$column}::text as value from {$table} t {$target['join']} where t.{$column} is not null";
                $bindings = [];
                if ($tenantId !== null) {
                    $sql .= " and {$target['tenant']} = ?";
                    $bindings[] = $tenantId;
                }
                if ($lastId !== null) {
                    $sql .= ' and t.id > ?';
                    $bindings[] = $lastId;
                }
                $rows = DB::select($sql.' order by t.id limit '.self::CHUNK, $bindings);
                if ($rows === []) {
                    break;
                }
                foreach ($rows as $row) {
                    $lastId = $row->pk;
                    $outcome = $this->convert($direction, $target['kind'], (string) $row->value, (string) $row->tenant_id, $context);
                    $report = $report->merge(match (true) {
                        $outcome === null => new StoredCopiesReport($dryRun, 1, 0, 0, 1),
                        $outcome === false => new StoredCopiesReport($dryRun, 1, 0, 0, 0, [['column' => $context, 'id' => (string) $row->pk, 'reason' => __('crypto.command.stored_copy_failed')]]),
                        $dryRun => new StoredCopiesReport($dryRun, 1, 1),
                        default => new StoredCopiesReport($dryRun, 1, 1, 1),
                    });
                    if (is_string($outcome) && ! $dryRun) {
                        if (! $paused) {
                            DB::statement("alter table {$table} disable trigger user");
                            $paused = true;
                        }
                        DB::update("update {$table} set {$column} = ".($target['kind'] === StoredCopyTargets::JSON ? '?::jsonb' : '?').' where id = ?', [$outcome, $row->pk]);
                    }
                }
            }
            if ($paused) {
                DB::statement("alter table {$table} enable trigger user");
            }
        });

        return $report;
    }

    /**
     * @return string|false|null The new stored text, null when the value is already in the wanted form, false when it could not be converted or the check failed.
     */
    private function convert(StoredCopiesDirection $direction, string $kind, string $stored, string $tenantId, string $context): string|false|null
    {
        try {
            $json = $kind === StoredCopyTargets::JSON;
            $plainText = $stored;
            $sealedText = null;
            if ($json) {
                $decoded = json_decode($stored, true, 512, JSON_THROW_ON_ERROR);
                if (is_string($decoded) && CompositionCipher::isSealed($decoded)) {
                    $sealedText = $decoded;
                }
            } elseif (CompositionCipher::isSealed($stored)) {
                $sealedText = $stored;
            }

            if ($direction === StoredCopiesDirection::Seal) {
                if ($sealedText !== null) {
                    return null;
                }
                $sealed = $this->cipher->seal($plainText, $tenantId, $context);
                if ($this->cipher->open($sealed, $tenantId, $context) !== $plainText) {
                    return false;
                }

                return $json ? json_encode($sealed, JSON_THROW_ON_ERROR) : $sealed;
            }

            if ($sealedText === null) {
                return null;
            }
            $plain = $this->cipher->open($sealedText, $tenantId, $context);
            if ($json) {
                json_decode($plain, true, 512, JSON_THROW_ON_ERROR);
            }

            return $plain;
        } catch (CompositionCryptoException $exception) {
            throw $exception;
        } catch (Throwable) {
            return false;
        }
    }
}
