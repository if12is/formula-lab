<?php

namespace App\Enums\ReferenceData;

use App\Enums\Concerns\HasOptions;

/** The two Codex Alimentarius standards whose tables E-02 extracts: vegetable oils (CXS 210) and animal fats (CXS 211). */
enum CodexStandard: string
{
    use HasOptions;

    case Cxs210 = 'cxs_210';
    case Cxs211 = 'cxs_211';
}
