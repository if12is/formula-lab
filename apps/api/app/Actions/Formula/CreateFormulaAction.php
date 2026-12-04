<?php

namespace App\Actions\Formula;

use App\Enums\ProductTier;
use App\Models\Formula;
use App\Models\Tenant;
use Illuminate\Database\QueryException;

/** Inserts the identity row of a formula (code, name, product type, tier). Versions come separately. */
final class CreateFormulaAction
{
    /**
     * @param  array{id?: string, code: string, name: string, product_type: string, tier?: ProductTier|string|null}  $data  `id` is given only by the desktop sync (V-07): a record made offline keeps the id it was made with.
     *
     * @throws QueryException When the code is already used inside the tenant.
     */
    public function __invoke(Tenant $tenant, array $data): Formula
    {
        $id = $data['id'] ?? null;
        unset($data['id']);

        $formula = new Formula([...$data, 'tenant_id' => $tenant->getKey()]);
        if ($id !== null) {
            $formula->setAttribute($formula->getKeyName(), $id);
        }
        $formula->save();

        return $formula;
    }
}
