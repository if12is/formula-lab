<?php

namespace App\Casts;

use App\Exceptions\Domain\CompositionCryptoException;
use App\Models\Contracts\EncryptsComposition;
use App\Services\Crypto\CompositionCipher;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * An array kept encrypted at rest (U-02, stored copies of a formulation: production snapshots, cost approvals, publications, Sanad outbox payloads).
 * The column stays jsonb: the stored value is one JSON string, "enc:v1:<sealed>", sealed by the SAME cipher and per-tenant key as the formula lines
 * (App\Services\Crypto\CompositionCipher); there is no second mechanism. Assigning keeps plain JSON in memory until the model is saved (HasEncryptedComposition seals it).
 * A stored value that is a plain JSON object/array is refused, never read as plaintext (unless config crypto.allow_legacy_plaintext is on during the migration window).
 *
 * @implements CastsAttributes<array<mixed>|null, array<mixed>|null>
 */
class EncryptedJson implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        if ($value === null) {
            return null;
        }
        $text = (string) $value;
        $decoded = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
        $context = EncryptedComposition::context($model, $key);
        if (is_string($decoded) && CompositionCipher::isSealed($decoded)) {
            $plain = app(CompositionCipher::class)->open($decoded, $this->tenantId($model), $context);

            return $this->array(json_decode($plain, true, 512, JSON_THROW_ON_ERROR), $context);
        }
        // Not yet stored: the caller's own just-assigned value (a new model, or a value changed and not saved).
        if (! $model->exists || $model->getRawOriginal($key) !== $text || config('crypto.allow_legacy_plaintext')) {
            return $this->array($decoded, $context);
        }

        throw CompositionCryptoException::notEncrypted($context);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }
        if (! is_array($value)) {
            throw new InvalidArgumentException("{$key} must be an array, got ".get_debug_type($value));
        }

        return json_encode($value, JSON_THROW_ON_ERROR);
    }

    /** @return array<mixed> */
    private function array(mixed $decoded, string $context): array
    {
        if (! is_array($decoded)) {
            throw CompositionCryptoException::decryptFailed($context);
        }

        return $decoded;
    }

    private function tenantId(Model $model): string
    {
        if (! $model instanceof EncryptsComposition) {
            throw new InvalidArgumentException($model::class.' must implement '.EncryptsComposition::class);
        }

        return $model->compositionTenantId();
    }
}
