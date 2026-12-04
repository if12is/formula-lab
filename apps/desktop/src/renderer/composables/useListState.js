import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';

/**
 * A list page's state (search, filters, sort) kept in the URL (the hash route's query), so Back from a record lands on the same
 * list, a reload keeps it, and "Clear filters" empties it. Values equal to their default stay out of the URL.
 *
 *   const list = useListState({ search: '', status: '', sort: 'code', dir: 'asc' });
 *   list.state.search; list.set({ search: 'abc' }); list.clear();
 */
export function useListState(defaults) {
    const route = useRoute();
    const router = useRouter();

    const state = computed(() => Object.fromEntries(Object.entries(defaults).map(([key, fallback]) => {
        const raw = route.query[key];

        return [key, raw === undefined ? fallback : typeof fallback === 'boolean' ? raw === '1' : String(raw)];
    })));

    function set(patch) {
        const next = { ...state.value, ...patch };
        const query = {};

        for (const [key, fallback] of Object.entries(defaults)) {
            if (next[key] !== fallback) {
                query[key] = typeof fallback === 'boolean' ? (next[key] ? '1' : '0') : next[key];
            }
        }

        router.replace({ query });
    }

    const active = computed(() => Object.keys(defaults).filter((key) => !['sort', 'dir'].includes(key) && state.value[key] !== defaults[key]).length);
    const sort = computed({
        get: () => ({ key: state.value.sort, dir: state.value.dir }),
        set: (next) => set({ sort: next?.key ?? defaults.sort, dir: next?.key ? (next.dir ?? 'asc') : defaults.dir }),
    });

    return { state, set, sort, active, clear: () => router.replace({ query: {} }) };
}
