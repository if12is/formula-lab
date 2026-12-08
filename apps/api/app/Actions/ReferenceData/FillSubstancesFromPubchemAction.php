<?php

namespace App\Actions\ReferenceData;

use App\Enums\ReferenceData\PubchemLookupStatus;
use App\Models\PubchemCompound;
use App\Models\Substance;

/**
 * E-04: links each found PubChem compound to the substance with the same CAS and fills the substance's molecular weight and formula ONLY where they
 * are empty. A value we already hold is never touched (a disagreement goes to the quality report). Which fields were filled from PubChem is kept on
 * the compound row (`applied_fields`), and the substance write is audited like any other, so the source of every filled value can be told.
 */
final class FillSubstancesFromPubchemAction
{
    /** @return array{linked: int, filled: int} */
    public function __invoke(): array
    {
        $linked = 0;
        $filled = 0;
        $substances = Substance::query()->whereNotNull('cas')->get()->keyBy('cas');

        foreach (PubchemCompound::query()->whereNull('removed_at')->get() as $compound) {
            $substance = $substances->get($compound->cas);

            if ($substance === null) {
                continue;
            }

            $applied = $compound->applied_fields;

            if ($compound->lookup_status === PubchemLookupStatus::Found) {
                $substance->withAuditReason("PubChem CID {$compound->cid}, read {$compound->retrieved_at->toDateString()} ({$compound->source_url})");

                if ($substance->mw === null && $compound->molecular_weight !== null) {
                    $substance->mw = $compound->molecular_weight;
                    $applied[] = 'mw';
                }

                if ($substance->formula === null && $compound->molecular_formula !== null) {
                    $substance->formula = $compound->molecular_formula;
                    $applied[] = 'formula';
                }

                if ($substance->isDirty()) {
                    $filled += count($substance->getDirty());
                    $substance->save();
                }
            }

            $compound->forceFill(['substance_id' => $substance->getKey(), 'applied_fields' => array_values(array_unique($applied))])->save();
            $linked++;
        }

        return ['linked' => $linked, 'filled' => $filled];
    }
}
