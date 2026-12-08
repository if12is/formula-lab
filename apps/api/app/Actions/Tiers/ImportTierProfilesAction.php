<?php

namespace App\Actions\Tiers;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Enums\DataVerification;
use App\Enums\ProductTier;
use App\Exceptions\Domain\InvalidTierProfilesDataException;
use App\Models\Source;
use App\Models\TierProfile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Loads the shipped tier profiles (J-02) for the current tenant. Every non-null figure must point at the file's source (`sources`) and the file
 * must call itself `self_reviewed`: this action never writes a profile as `verified`. A profile that already exists is left alone, so a person's
 * edit is never overwritten. Safe to run again.
 */
final class ImportTierProfilesAction
{
    public function __construct(
        private readonly EnsureDefaultTenantAction $ensureDefaultTenant,
        private readonly SaveTierProfileAction $saveProfile,
    ) {}

    /**
     * @return array{created: int, kept: int}
     *
     * @throws InvalidTierProfilesDataException When the file claims more than a self-review or a figure has no source.
     */
    public function __invoke(): array
    {
        $document = $this->document();

        if (($document['review'] ?? null) !== DataVerification::SelfReviewed->value) {
            throw InvalidTierProfilesDataException::reviewNotSelfReviewed();
        }

        foreach ($document['profiles'] as $profile) {
            $this->assertEveryFigureHasASource($profile);
        }

        return DB::transaction(function () use ($document): array {
            $tenantId = ($this->ensureDefaultTenant)()->getKey();
            $source = Source::query()->firstOrCreate(
                ['kind' => $document['source']['kind'], 'title' => $document['source']['title'], 'tenant_id' => null],
                ['url' => $document['source']['url'], 'retrieved_at' => $document['source']['retrievedOn']],
            );
            $created = 0;
            $kept = 0;

            foreach ($document['profiles'] as $profile) {
                $tier = ProductTier::from($profile['tier']);

                if (TierProfile::query()->where('tenant_id', $tenantId)->where('product_type', $profile['productType'])->where('tier', $tier)->exists()) {
                    $kept++;

                    continue;
                }

                ($this->saveProfile)($tenantId, $profile['productType'], $tier, [
                    'targetRetailPrice' => $profile['targetRetailPrice'],
                    'constraints' => $profile['constraints'],
                ], $source->getKey(), DataVerification::SelfReviewed);
                $created++;
            }

            return ['created' => $created, 'kept' => $kept];
        });
    }

    /** @return array<string, mixed> */
    private function document(): array
    {
        $path = (string) config('tiers.data_path');
        $decoded = json_decode((string) file_get_contents($path), true);

        if (! is_array($decoded)) {
            throw new RuntimeException("Tier profiles data file [{$path}] is not valid JSON.");
        }

        return $decoded;
    }

    /** @param  array<string, mixed>  $profile */
    private function assertEveryFigureHasASource(array $profile): void
    {
        $sources = $profile['sources'] ?? [];
        $constraints = $profile['constraints'];
        $figures = [
            'targetRetailPrice' => $profile['targetRetailPrice']['value'] ?? null,
            'totalActiveMinPct' => $constraints['totalActiveMinPct'],
            'totalActiveMaxPct' => $constraints['totalActiveMaxPct'],
            'maxCostEGPperKg' => $constraints['maxCostEGPperKg'],
        ];
        foreach ($constraints['functionBounds'] as $bound) {
            $figures["functionBounds.{$bound['function']}"] = ($bound['min'] ?? null) ?? ($bound['max'] ?? null);
        }
        foreach ($constraints['materialBounds'] as $bound) {
            $figures["materialBounds.{$bound['materialId']}"] = ($bound['min'] ?? null) ?? ($bound['max'] ?? null);
        }

        foreach ($figures as $field => $value) {
            if ($value !== null && empty($sources[$field])) {
                throw InvalidTierProfilesDataException::unsourced($profile['productType'], $profile['tier'], $field);
            }
        }
    }
}
