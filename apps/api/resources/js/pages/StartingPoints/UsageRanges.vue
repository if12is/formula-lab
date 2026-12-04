<script setup>
/**
 * Reported usage ranges (E-06): what manufacturers REPORTED for each substance in each product category (EPA CPDat), as how many records
 * and the lowest, median and highest percent (w/w). A statistic of published figures: never a limit and never a recommendation, so the page
 * says so first and shows the number of records and documents next to every figure (few records = a weak signal). Read-only: the import
 * runs from the command line and the page says where the numbers came from.
 */
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { Alert, Badge, Button, DataTable, EmptyState, PageHeader, Pagination } from '@kit';
import ListFilters from '../../components/list/ListFilters.vue';
import ConfidenceBadge from '../../components/materials/ConfidenceBadge.vue';
import ReferenceSourcePanel from '../../components/referencedata/ReferenceSourcePanel.vue';
import { useI18n } from '../../composables/useI18n';
import { useListQuery } from '../../composables/useListQuery';

const props = defineProps({
    list: { type: Object, required: true },
    sources: { type: Array, required: true },
    excluded: { type: Array, required: true },
    rows: { type: Object, default: null },
    licence: { type: Object, required: true },
    importCommand: { type: String, required: true },
    urls: { type: Object, required: true },
});

const { t } = useI18n();
const query = useListQuery(props.list.schema);
const filtered = computed(() => query.activeCount.value > 0);

const columns = computed(() => [
    { key: 'substance', label: t('usage_ranges.columns.substance'), sortable: true },
    { key: 'category', label: t('usage_ranges.columns.category'), sortable: true, hideBelow: 'sm' },
    { key: 'records', label: t('usage_ranges.columns.records'), sortable: true, hideBelow: 'md' },
    { key: 'min', label: t('usage_ranges.columns.min'), hideBelow: 'lg' },
    { key: 'median', label: t('usage_ranges.columns.median'), sortable: true },
    { key: 'max', label: t('usage_ranges.columns.max'), sortable: true },
    { key: 'confidence', label: t('usage_ranges.columns.confidence'), hideBelow: 'xl' },
]);

const excludedText = computed(() => props.excluded.map((item) => `${t(`usage_ranges.excluded.${item.reason}`)}: ${item.count}`).join(' · '));
</script>

<template>
    <Head :title="t('usage_ranges.title')" />
    <div class="kit-page is-full">
        <PageHeader :title="t('usage_ranges.title')" :description="t('usage_ranges.description')">
            <template #actions>
                <Button variant="secondary" icon="ph:arrow-right" :href="urls.startingPoints" data-testid="usage-back">{{ t('usage_ranges.back') }}</Button>
            </template>
        </PageHeader>

        <Alert tone="warning" icon="ph:chart-bar" class="mb-4" data-testid="usage-notice" :title="t('usage_ranges.notice_title')">{{ t('usage_ranges.notice') }}</Alert>

        <div class="flex flex-col gap-4">
            <ReferenceSourcePanel :sources="sources" :licence="licence" :import-command="importCommand" />
            <p v-if="rows" class="text-label text-ink-3" data-testid="usage-rows">
                {{ t('usage_ranges.source.rows', { read: rows.read, scope: rows.in_scope, used: rows.used }) }}
                <template v-if="excluded.length"> · {{ t('usage_ranges.source.excluded', { list: excludedText }) }}</template>
            </p>

            <ListFilters :query="query" />

            <DataTable
                :columns="columns"
                :rows="list.rows"
                row-key="id"
                :mobile-columns="['substance', 'median']"
                v-model:sort="query.sort.value"
                :busy="query.busy.value"
                :title="t('usage_ranges.title')"
                :count="list.meta.total"
                data-testid="usage-table"
            >
                <template #cell-substance="{ row }">
                    <span class="font-semibold text-ink" dir="auto">{{ row.substance }}</span>
                    <Badge v-if="row.removed" tone="warning" class="ms-2">{{ t('usage_ranges.status.removed') }}</Badge>
                    <span v-if="row.cas" class="block text-label text-ink-3"><bdi dir="ltr" class="tnum">{{ row.cas }}</bdi></span>
                </template>
                <template #cell-category="{ row }">
                    <span dir="auto">{{ row.type ?? row.family }}</span>
                    <span class="block text-label text-ink-3" dir="auto">{{ row.type ? `${row.general} › ${row.family}` : row.general }}</span>
                </template>
                <template #cell-records="{ row }"><bdi dir="ltr" class="tnum">{{ row.records }} / {{ row.documents }}</bdi></template>
                <template #cell-min="{ row }"><bdi dir="ltr" class="tnum">{{ row.min }}</bdi></template>
                <template #cell-median="{ row }"><bdi dir="ltr" class="tnum font-semibold">{{ row.median }}</bdi></template>
                <template #cell-max="{ row }"><bdi dir="ltr" class="tnum">{{ row.max }}</bdi></template>
                <template #cell-confidence="{ row }"><ConfidenceBadge :confidence="row.confidence" /></template>
                <template #empty>
                    <EmptyState
                        compact
                        :icon="filtered ? 'ph:funnel-x' : 'ph:chart-bar'"
                        :title="filtered ? t('filters.filtered_empty_title') : t('usage_ranges.empty_title')"
                        :description="filtered ? t('filters.filtered_empty_description') : t('usage_ranges.empty_description')"
                    />
                </template>
            </DataTable>
            <Pagination v-model:page="query.page.value" v-model:per-page="query.per.value" :total="list.meta.total" :per-page-options="list.schema.perPageOptions" />
        </div>
    </div>
</template>
