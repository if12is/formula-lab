<?php

namespace App\Actions\Packaging;

use App\Models\PackagingBom;

/** Saves the fill spec of a packaging BOM: nominal volume, overfill %, headspace % and the measured product density with its source. */
final class UpdatePackagingBomFillAction
{
    /** @param  array<string, mixed>  $data */
    public function __invoke(PackagingBom $bom, array $data): PackagingBom
    {
        $bom->update($data);

        return $bom;
    }
}
