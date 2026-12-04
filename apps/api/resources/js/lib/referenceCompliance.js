/**
 * The bridge between the compliance panel and the engine's regulatory screening (@fl/engine evaluateReferenceCompliance,
 * referenceCandidateCas): the imported CosIng and IFRA rows read as rules. The browser decides nothing: it asks the server for the
 * rows whose CAS numbers are in the formula, hands them to the engine with the formula's lines and compositions, and shows what comes back.
 */
import { evaluateReferenceCompliance, referenceCandidateCas } from '@fl/engine';
import { formulaComposition } from './compliance';

/** The CAS numbers the formula's materials contain: what the reference tables are asked about (sorted, so the same formula asks the same). */
export function referenceCas(lines, materials) {
    return referenceCandidateCas(formulaComposition(lines, materials));
}

/** A formula family is screened with CosIng only when its group is one the owner configured as cosmetic. */
export const cosingApplies = (familyGroup, cosingFamilyGroups) => familyGroup !== null && familyGroup !== undefined && cosingFamilyGroups.includes(familyGroup);

/**
 * The engine's screening of the formula: { ok: true, report } or { ok: false, missing }. `data` is the server's answer
 * ({ rows, ifraCategories, options, cosingFamilyGroups }) or null while there is none (then the rows are empty: only the composition gaps show).
 */
export function screenReference({ lines, materials, productType, familyGroup, ifraCategory, data }) {
    const composition = formulaComposition(lines, materials);
    const groups = data?.cosingFamilyGroups ?? [];
    const result = evaluateReferenceCompliance({
        formula: composition,
        rows: data?.rows ?? { cosing: [], ifra: [] },
        productType,
        ifraCategory: (ifraCategory ?? '').trim() === '' ? undefined : ifraCategory,
        ifraCategories: data?.ifraCategories ?? [],
        options: {
            cosingApplies: cosingApplies(familyGroup, groups),
            cosingPercentBasis: data?.options?.cosingPercentBasis ?? null,
            ifraPercentBasis: data?.options?.ifraPercentBasis ?? null,
        },
    });

    return result.ok ? { ok: true, report: result.value, cosingApplies: cosingApplies(familyGroup, groups) } : { ok: false, missing: result.missing };
}
