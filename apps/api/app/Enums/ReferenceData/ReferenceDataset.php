<?php

namespace App\Enums\ReferenceData;

use App\Enums\Concerns\HasOptions;

/** One imported reference dataset (a row of reference_imports). The five CosIng annexes are separate datasets: each has its own file, hash and "last update". */
enum ReferenceDataset: string
{
    use HasOptions;

    case CosingAnnexII = 'cosing_annex_ii';
    case CosingAnnexIII = 'cosing_annex_iii';
    case CosingAnnexIV = 'cosing_annex_iv';
    case CosingAnnexV = 'cosing_annex_v';
    case CosingAnnexVI = 'cosing_annex_vi';
    case IfraStandards = 'ifra_standards';
    case IfraCategories = 'ifra_categories';

    public static function forAnnex(CosingAnnex $annex): self
    {
        return self::from('cosing_annex_'.strtolower($annex->value));
    }
}
