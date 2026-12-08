<?php

namespace App\Support\ReferenceData;

use App\Enums\ReferenceData\SoapCodexVerdict;
use App\Support\DecimalCompare;

/**
 * E-08: sets one soapformulator.com value against the Codex range of the same oil and property. Pure, and exact: values are decimal text compared with
 * DecimalCompare (no float, no arithmetic), a bound is inclusive and a missing bound is open. The soapformulator side is the range it prints (min and max)
 * or, when it prints only a typical value, that single value; a record with a minimum and no maximum (or the reverse) is open on the other side, so it can
 * never be called inside a bounded Codex range. The verdict is a prompt for a person to look, never a ruling on which source is right.
 */
final class SoapCodexComparator
{
    /**
     * @param  array{min: string|null, max: string|null, typical: string|null}  $soap
     * @param  array{min: string|null, max: string|null}  $codex
     */
    public function compare(array $soap, array $codex): SoapCodexVerdict
    {
        [$soapLow, $soapHigh] = $this->interval($soap);

        if ($codex['min'] === null && $codex['max'] === null) {
            return SoapCodexVerdict::NoCodex;
        }

        $disjoint = ($soapHigh !== null && $codex['min'] !== null && DecimalCompare::compare($soapHigh, $codex['min']) < 0)
            || ($soapLow !== null && $codex['max'] !== null && DecimalCompare::compare($codex['max'], $soapLow) < 0);

        if ($disjoint) {
            return SoapCodexVerdict::Conflict;
        }

        $insideLow = $codex['min'] === null || ($soapLow !== null && DecimalCompare::compare($soapLow, $codex['min']) >= 0);
        $insideHigh = $codex['max'] === null || ($soapHigh !== null && DecimalCompare::compare($soapHigh, $codex['max']) <= 0);

        return $insideLow && $insideHigh ? SoapCodexVerdict::Consistent : SoapCodexVerdict::Partial;
    }

    /**
     * @param  array{min: string|null, max: string|null, typical: string|null}  $soap
     * @return array{0: string|null, 1: string|null} The low and high end of what the record states (null = open).
     */
    private function interval(array $soap): array
    {
        if ($soap['min'] === null && $soap['max'] === null) {
            return [$soap['typical'], $soap['typical']];
        }

        return [$soap['min'], $soap['max']];
    }
}
