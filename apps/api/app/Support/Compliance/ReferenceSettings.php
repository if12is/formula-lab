<?php

namespace App\Support\Compliance;

use App\Exceptions\Domain\ReferenceSettingsException;

/**
 * The decisions the imported CosIng / IFRA rows do not settle (config/compliance_reference.php), in the shape the engine takes them
 * (packages/engine src/compliance/reference-rules.ts `ReferenceOptions`). An unknown basis is an error, never a silent fallback.
 */
final class ReferenceSettings
{
    /** The only percent basis the engine understands. */
    public const KNOWN_BASES = ['w/w'];

    /**
     * @return array{cosingPercentBasis: array{basis: string, reference: string, origin: string, decidedAt: string|null, decidedBy: string|null, verified: bool}|null, ifraPercentBasis: array{basis: string, reference: string, origin: string, decidedAt: string|null, decidedBy: string|null, verified: bool}|null}
     *
     * @throws ReferenceSettingsException
     */
    public function options(): array
    {
        return [
            'cosingPercentBasis' => $this->decision('cosing_percent_basis'),
            'ifraPercentBasis' => $this->decision('ifra_percent_basis'),
        ];
    }

    /** @return list<string> */
    public function cosingFamilyGroups(): array
    {
        return array_values(array_map('strval', (array) config('compliance_reference.cosing_family_groups', [])));
    }

    /** A short text that changes whenever a setting that changes the rules changes (the coverage cache key). */
    public function fingerprint(): string
    {
        return hash('sha256', json_encode([$this->options(), $this->cosingFamilyGroups()], JSON_THROW_ON_ERROR));
    }

    /** @return array{basis: string, reference: string, origin: string, decidedAt: string|null, decidedBy: string|null, verified: bool}|null */
    private function decision(string $key): ?array
    {
        $basis = config("compliance_reference.{$key}");

        if ($basis === null || $basis === '') {
            return null;
        }

        if (! in_array($basis, self::KNOWN_BASES, true)) {
            throw ReferenceSettingsException::unknownBasis($key, (string) $basis, implode(', ', self::KNOWN_BASES));
        }

        $decidedAt = config("compliance_reference.{$key}_decided_at");
        $decidedBy = config("compliance_reference.{$key}_decided_by");

        return [
            'basis' => (string) $basis,
            'reference' => (string) config("compliance_reference.{$key}_reference", ''),
            'origin' => (string) config("compliance_reference.{$key}_origin", 'source_text'),
            'decidedAt' => $decidedAt === null ? null : (string) $decidedAt,
            'decidedBy' => $decidedBy === null ? null : (string) $decidedBy,
            'verified' => (bool) config("compliance_reference.{$key}_verified", true),
        ];
    }
}
