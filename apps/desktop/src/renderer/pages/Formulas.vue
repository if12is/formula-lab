<script setup>
/** The formulas on this device: search, status and "pending only" filters, sort, clear — all kept in the URL; pending local edits are marked. */
import { computed, onMounted, ref } from 'vue';
import { Badge, Button, DataTable, FilterBar, PageHeader } from '@kit';
import { useApi } from '../composables/useApi';
import { useListState } from '../composables/useListState';
import { useT } from '../composables/useT';

const { t } = useT();
const { call } = useApi();
const list = useListState({ search: '', status: '', pending: false, sort: 'code', dir: 'asc' });
const rows = ref([]);

onMounted(async () => { rows.value = await call('formulas', ''); });

const filters = computed(() => [
    { key: 'status', label: t('formulas.filter.status'), icon: 'ph:circle-half', options: ['draft', 'lab_testing', 'approved', 'rejected'].map((value) => ({ value, label: t(`formulas.status.${value}`) })) },
    { key: 'pending', type: 'flag', label: t('formulas.filter.pending'), chip: t('formulas.filter.pending') },
]);
const visible = computed(() => {
    const { search, status, pending, sort, dir } = list.state.value;
    const needle = search.trim().toLowerCase();
    const rank = (v) => (v === null || v === undefined ? '' : String(v));
    const numeric = sort === 'latest_version';

    return rows.value
        .filter((r) => (status === '' || r.latest_status === status) && (!pending || r.pending) && (needle === '' || [r.code, r.name, r.product_type].some((v) => rank(v).toLowerCase().includes(needle))))
        .toSorted((a, b) => (numeric ? (a[sort] ?? 0) - (b[sort] ?? 0) : rank(a[sort]).localeCompare(rank(b[sort]), 'ar')) * (dir === 'desc' ? -1 : 1));
});
const columns = computed(() => [
    { key: 'code', label: t('formulas.columns.code'), sortable: true },
    { key: 'name', label: t('formulas.columns.name'), sortable: true },
    { key: 'product_type', label: t('formulas.columns.product_type'), sortable: true, hideBelow: 'md' },
    { key: 'latest_version', label: t('formulas.columns.latest_version'), sortable: true, align: 'end' },
    { key: 'latest_status', label: t('formulas.columns.latest_status'), sortable: true },
]);
</script>

<template>
    <div class="kit-page is-full">
        <PageHeader :title="t('formulas.title')" :description="t('formulas.description')">
            <template #actions><Button href="/formulas/new" icon="ph:plus" data-testid="new-formula">{{ t('formulas.new') }}</Button></template>
        </PageHeader>
        <div class="flex flex-col gap-4">
            <FilterBar
                :search="list.state.value.search"
                :values="{ status: list.state.value.status || null, pending: list.state.value.pending || null }"
                :filters="filters"
                :search-placeholder="t('common.search')"
                @update:search="(v) => list.set({ search: v ?? '' })"
                @update:values="(v) => list.set({ status: v.status ?? '', pending: Boolean(v.pending) })"
            />
            <DataTable
                :columns="columns"
                :rows="visible"
                row-key="id"
                sort-local
                :sort="list.sort.value"
                :row-href="(row) => `/formulas/${row.id}`"
                :mobile-columns="['code', 'name', 'latest_status']"
                data-testid="formulas-table"
                @update:sort="(s) => (list.sort.value = s)"
            >
                <template #cell-code="{ row }"><bdi dir="ltr">{{ row.code }}</bdi> <Badge v-if="row.pending" tone="warning" size="sm" dot>{{ t('common.pending') }}</Badge></template>
                <template #cell-latest_version="{ row }"><bdi dir="ltr">{{ row.latest_version ?? t('common.none') }}</bdi></template>
                <template #cell-latest_status="{ row }"><Badge v-if="row.latest_status" :tone="row.latest_status === 'approved' ? 'success' : 'neutral'">{{ t(`formulas.status.${row.latest_status}`) }}</Badge></template>
            </DataTable>
            <Button v-if="list.active.value" variant="ghost" size="sm" class="self-start" data-testid="clear-filters" @click="list.clear">{{ t('common.clear') }}</Button>
        </div>
    </div>
</template>
