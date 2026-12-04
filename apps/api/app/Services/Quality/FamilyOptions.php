<?php

namespace App\Services\Quality;

use App\Models\Formula;
use App\Models\ProductFamily;

/** The product families a quality list can be filtered by: each product type in use, named by the family registry when it has the code, else by the code itself. */
final class FamilyOptions
{
    /**
     * @param  list<string>  $codes
     * @return list<array{value: string, label: string}>
     */
    public function forCodes(array $codes): array
    {
        $names = ProductFamily::query()->whereIn('code', $codes)->get()->mapWithKeys(fn (ProductFamily $family): array => [$family->code => $family->displayName()]);

        return array_map(fn (string $code): array => ['value' => $code, 'label' => $names->get($code, $code)], $codes);
    }

    /** @return list<array{value: string, label: string}> Every product type any product of the tenant has. */
    public function forTenant(string $tenantId): array
    {
        return $this->forCodes(Formula::query()->where('tenant_id', $tenantId)->distinct()->orderBy('product_type')->pluck('product_type')->all());
    }
}
