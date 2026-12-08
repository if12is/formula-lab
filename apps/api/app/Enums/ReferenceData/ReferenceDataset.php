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
    case CodexOils = 'codex_oils';
    case DidList = 'did_list';
    case FrameFormulations = 'frame_formulations';
    case ObfProducts = 'obf_products';
    case PubchemCompounds = 'pubchem_compounds';
    case SoapOils = 'soap_oils';

    public static function forAnnex(CosingAnnex $annex): self
    {
        return self::from('cosing_annex_'.strtolower($annex->value));
    }

    /** The entry of config/reference_data.php `licences` this dataset falls under (E-12). */
    public function licenceKey(): string
    {
        return (string) config('reference_data.licence_sources.'.$this->value);
    }

    /** The confidence level its rows are stored with: the licence entry's, so a standard (L3) and a database (L4) are told apart. */
    public function confidence(): string
    {
        return (string) (config('reference_data.licences.'.$this->licenceKey().'.confidence') ?? config('reference_data.confidence'));
    }
}
