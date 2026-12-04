<?php

namespace App\Actions\Landed;

use App\Models\CoaExtraction;
use App\Models\CoaLotLink;
use App\Models\SanadPurchaseLine;

/** Records a person's decision that a certificate belongs to an intake line (append-only: the newest link of the line is the one in force). */
final class LinkPurchaseLineCoaAction
{
    public function __invoke(SanadPurchaseLine $line, CoaExtraction $coa, string $reason, ?int $userId): CoaLotLink
    {
        return CoaLotLink::query()->create([
            'tenant_id' => $line->tenant_id,
            'sanad_purchase_line_uuid' => $line->getKey(),
            'coa_extraction_id' => $coa->getKey(),
            'linked_by' => $userId,
            'linked_at' => now(),
            'reason' => trim($reason),
        ]);
    }
}
