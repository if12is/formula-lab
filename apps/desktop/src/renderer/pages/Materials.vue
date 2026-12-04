<script setup>
/** The materials pulled from the server (read-only here): search, status filter, sort and "clear filters", all kept in the URL. */
import { computed, onMounted, ref } from 'vue';
import { Badge, Button, DataTable, FilterBar, PageHeader } from '@kit';
import { useApi } from '../composables/useApi';
import { useListState } from '../composables/useListState';
import { useT } from '../composables/useT';

const { t } = useT();
const { call } = useApi();
const list = useListState({ search: '', status: '', sort: 'trade_name', dir: 'asc' });
const rows = ref([]);

onMounted(async () => { rows.value = await call('materials', ''); });

const filters = computed(() => [{ key: 'status', label: t('materials.columns.status'), icon: 'ph:circle-half', options: ['active', 'draft'].map((value) => ({ value, label: t(`materials.status.${value}`) })) }]);
const visible = computed(() => {
    const needle = list.state.value.search.trim().toLowerCase();
    const { status, sort, dir } = list.state.value;
    const rank = (v) => (v === null || v === undefined ? '' : String(v));

    return rows.value
        .filter((r) => (status === '' || r.status === status) && (needle === '' || [r.trade_name, r.grade, r.function].some((v) => rank(v).toLowerCase().includes(needle))))
        .toSorted((a, b) => rank(a[sort]).localeCompare(rank(b[sort]), 'ar') * (dir === 'desc' ? -1 : 1));
});
const columns = computed(() => [
    { key: 'trade_name', label: t('materials.columns.trade_name'), sortable: true },
    { key: 'grade', label: t('materials.columns.grade'), sortable: true, hideBelow: 'md' },
    { key: 'function', label: t('materials.columns.function'), sortable: true, hideBelow: 'md' },
    { key: 'status', label: t('materials.columns.status'), sortable: true },
    { key: 'prices', label: t('materials.columns.prices'), align: 'end', sortable: true },
]);
</script>

<template>
    <div class="kit-page is-full">
        <PageHeader :title="t('materials.title')" :description="t('materials.description')" />
        <div class="flex flex-col gap-4">
            <FilterBar
                :search="list.state.value.search"
                :values="{ status: list.state.value.status || null }"
                :filters="filters"
                :search-placeholder="t('common.search')"
                @update:search="(v) => list.set({ search: v ?? '' })"
                @update:values="(v) => list.set({ status: v.status ?? '' })"
            >
                <template #end><Button v-if="list.active.value" variant="ghost" size="sm" data-testid="clear-filters" @click="list.clear">{{ t('common.clear') }}</Button></template>
            </FilterBar>
            <DataTable :columns="columns" :rows="visible" row-key="id" sort-local :sort="list.sort.value" :mobile-columns="['trade_name', 'status', 'prices']" data-testid="materials-table" @update:sort="(s) => (list.sort.value = s)">
                <template #cell-status="{ row }"><Badge :tone="row.status === 'active' ? 'success' : 'neutral'">{{ t(`materials.status.${row.status}`) }}</Badge></template>
                <template #cell-prices="{ row }"><bdi dir="ltr">{{ row.prices }}</bdi></template>
            </DataTable>
        </div>
    </div>
</template>
