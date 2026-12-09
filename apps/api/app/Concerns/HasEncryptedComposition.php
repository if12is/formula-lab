<?php

namespace App\Concerns;

use App\Casts\EncryptedComposition;
use App\Casts\EncryptedJson;
use App\Exceptions\Domain\CompositionCryptoException;
use App\Models\Contracts\EncryptsComposition;
use App\Services\Crypto\CompositionCipher;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * Seals the encrypted columns of a model just before every save, so a row never reaches the database (or the audit log, which
 * records the stored attributes) in plaintext. Reading goes through the EncryptedComposition cast.
 *
 * @mixin Model
 */
trait HasEncryptedComposition
{
    public static function bootHasEncryptedComposition(): void
    {
        static::saving(function (Model&EncryptsComposition $model): void {
            $cipher = app(CompositionCipher::class);
            foreach ($model->encryptedColumns() as $column) {
                $value = $model->getAttributes()[$column] ?? null;
                if ($value === null) {
                    continue;
                }
                $json = self::isJsonColumn($model, $column);
                if (self::isStoredSealed((string) $value, $json)) {
                    continue;
                }
                if ($model->exists && ! $model->isDirty($column)) {
                    continue;
                }
                $sealed = $cipher->seal((string) $value, $model->compositionTenantId(), EncryptedComposition::context($model, $column));
                // A jsonb column stores the sealed text as one JSON string.
                $model->setRawAttributes([...$model->getAttributes(), $column => $json ? json_encode($sealed, JSON_THROW_ON_ERROR) : $sealed], false);
            }
        });
    }

    /** The tenant of a row that has its own tenant_id: the one it says, or (a new row, stamped later by BelongsToTenant) the signed-in tenant's. */
    protected function ownCompositionTenantId(): string
    {
        $tenantId = $this->getAttributes()['tenant_id'] ?? app(CurrentTenant::class)->id();
        if (! is_string($tenantId) || $tenantId === '') {
            throw CompositionCryptoException::tenantUnknown((string) $this->getKey());
        }

        return $tenantId;
    }

    private static function isJsonColumn(Model $model, string $column): bool
    {
        return str_starts_with((string) ($model->getCasts()[$column] ?? ''), EncryptedJson::class);
    }

    /** Whether the raw attribute already holds ciphertext (for a jsonb column: a JSON string that starts with the prefix). */
    private static function isStoredSealed(string $value, bool $json): bool
    {
        if (! $json) {
            return CompositionCipher::isSealed($value);
        }
        $decoded = json_decode($value, true);

        return is_string($decoded) && CompositionCipher::isSealed($decoded);
    }
}
