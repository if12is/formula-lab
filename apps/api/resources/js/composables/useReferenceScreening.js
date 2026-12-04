import { computed, ref, watch } from 'vue';
import { postJson } from '../lib/http';
import { path } from '../lib/routes';
import { complianceState } from '../lib/compliance';
import { referenceCas, screenReference } from '../lib/referenceCompliance';

/** Most CAS numbers one request may carry (config/compliance_reference.php max_cas_per_request); more are asked in several requests. */
const CHUNK = 400;

/**
 * The regulatory screening (CosIng + IFRA reference rows) of the formula being edited. It asks the server for the reference rows of the
 * CAS numbers in the formula's materials (only when that set changes), and lets the engine screen the formula with them.
 *
 *   const reference = useReferenceScreening({ draft, formula, ifraCategory });
 *   reference.status   'idle' | 'loading' | 'ready' | 'error'
 *   reference.result   { ok, report } of the engine, null until the rows are in
 */
export function useReferenceScreening({ draft, formula, ifraCategory }) {
    const status = ref('idle');
    const data = ref(null);
    const loadedKey = ref(null);
    const ready = computed(() => complianceState(draft.lines.value) === 'ready');
    const cas = computed(() => (ready.value ? referenceCas(draft.lines.value, draft.materials) : []));
    const key = computed(() => cas.value.join('|'));
    let timer = null;
    let sequence = 0;

    async function load(numbers, forKey) {
        const mine = ++sequence;
        status.value = 'loading';

        try {
            const chunks = [];
            for (let i = 0; i < numbers.length; i += CHUNK) {
                chunks.push(numbers.slice(i, i + CHUNK));
            }
            const answers = [];
            for (const chunk of chunks) {
                const response = await postJson(path('compliance.reference.rows'), { cas: chunk });
                if (!response.ok) {
                    throw new Error('reference rows refused');
                }
                answers.push(response.data);
            }
            if (mine !== sequence) {
                return;
            }
            data.value = {
                ...answers[0],
                rows: { cosing: answers.flatMap((a) => a.rows.cosing), ifra: answers.flatMap((a) => a.rows.ifra) },
            };
            loadedKey.value = forKey;
            status.value = 'ready';
        } catch {
            if (mine === sequence) {
                status.value = 'error';
            }
        }
    }

    watch([ready, key], ([isReady, value]) => {
        clearTimeout(timer);

        if (!isReady) {
            status.value = 'idle';
            return;
        }

        if (value === '') {
            // No CAS number in any composition: nothing to ask; the engine still reports the materials that cannot be screened.
            sequence += 1;
            data.value = null;
            loadedKey.value = '';
            status.value = 'ready';
            return;
        }

        status.value = 'loading';
        timer = setTimeout(() => load(cas.value, value), 350);
    }, { immediate: true });

    const result = computed(() => {
        if (!ready.value || status.value === 'error' || loadedKey.value !== key.value || status.value === 'loading') {
            return null;
        }

        return screenReference({
            lines: draft.lines.value,
            materials: draft.materials,
            productType: formula.product_type,
            familyGroup: formula.family_group ?? null,
            ifraCategory: ifraCategory.value,
            data: data.value,
        });
    });

    return { status, result };
}
