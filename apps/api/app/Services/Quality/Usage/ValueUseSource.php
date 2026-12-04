<?php

namespace App\Services\Quality\Usage;

use App\Models\Formula;
use App\Support\DTOs\ValueUse;
use Illuminate\Support\Collection;

/** X-01: one kind of real calculation and the values it read, taken from the app's records as the calculation reads them. */
interface ValueUseSource
{
    /**
     * @param  Collection<int, Formula>  $formulas  The tenant's products.
     * @return list<ValueUse>
     */
    public function collect(Collection $formulas): array;
}
