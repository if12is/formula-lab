<?php

use App\Actions\Crypto\RewriteStoredCopiesAction;
use App\Enums\Crypto\StoredCopiesDirection;
use App\Exceptions\Domain\CompositionCryptoException;
use Illuminate\Database\Migrations\Migration;

/**
 * U-02 (OWNER-DECISIONS 23): the stored copies of a formulation (production order and batch snapshots, cost approval prices, publications, Sanad outbox payloads,
 * lab and process notes) are sealed with the tenant's key, the same mechanism as formula_lines. The columns keep their types: a jsonb column holds one JSON string
 * "enc:v1:...", a text column the same prefix. Nothing about the data changes, so every hash and every screen reads the same.
 *
 * It runs inside the migration's transaction and is idempotent. Existing rows are rewritten only when they exist; an empty database needs no key. With rows and no
 * APP_MASTER_KEY it stops with a translated error and changes nothing. down() opens every sealed value again (it needs the same master key), so a rollback never
 * leaves ciphertext that the older code could not read.
 */
return new class extends Migration
{
    public function up(): void
    {
        $report = app(RewriteStoredCopiesAction::class)(StoredCopiesDirection::Seal);
        if (! $report->succeeded()) {
            throw CompositionCryptoException::storedCopyFailed($report->failures[0]['column'].' #'.$report->failures[0]['id']);
        }
    }

    public function down(): void
    {
        $report = app(RewriteStoredCopiesAction::class)(StoredCopiesDirection::Open);
        if (! $report->succeeded()) {
            throw CompositionCryptoException::storedCopyFailed($report->failures[0]['column'].' #'.$report->failures[0]['id']);
        }
    }
};
