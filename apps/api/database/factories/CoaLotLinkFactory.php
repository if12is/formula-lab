<?php

namespace Database\Factories;

use App\Actions\Tenancy\EnsureDefaultTenantAction;
use App\Models\CoaExtraction;
use App\Models\CoaLotLink;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CoaLotLink> */
class CoaLotLinkFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'tenant_id' => fn (): string => (string) app(EnsureDefaultTenantAction::class)()->getKey(),
            'sanad_purchase_line_uuid' => fake()->uuid(),
            'coa_extraction_id' => CoaExtraction::factory(),
            'linked_by' => null,
            'linked_at' => now(),
            'reason' => 'Test link',
        ];
    }
}
