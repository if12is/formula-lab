<script setup>
/**
 * W-03: the waste and the yield of every closed batch, recorded when it closed from the figures on the batch (the engine's `batchOutcome`). What was
 * not recorded shows why and is never a zero. The summary describes the figures in view; it compares them with nothing.
 */
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { Alert, Badge, Button, DataTable, EmptyState, PageHeader, Pagination, StatCard } from '@kit';
import ListFilters from '../../components/list/ListFilters.vue';
import DescribedFigures from '../../components/quality/DescribedFigures.vue';
import MeasurementTabs from '../../components/quality/MeasurementTabs.vue';
import { useI18n } from '../../composables/useI18n';
import { useListQuery } from '../../composables/useListQuery';

const props = defineProps({
    list: { type: Object, required: true },
    summary: { type: Object, required: true },
});

const { t } = useI18n();
const query = useListQuery(props.list.schema);
const filtered = computed(() => query.activeCount.value > 0);

const columns = computed(() => [
    { key: 'batch', label: t('measurements.batches.columns.batch'), sortable: true },
    { key: 'formula', label: t('measurements.batches.columns.formula'), sortable: true, hideBelow: 'md' },
    { key: 'date', label: t('measurements.batches.columns.date'), sortable: true, hideBelow: 'md' },
    { key: 'waste', label: t('measurements.batches.columns.waste'), sortable: true },
    { key: 'yield', label: t('measurements.batches.columns.yield'), sortable: true },
    { key: 'source', label: t('measurements.batches.columns.source'), hideBelow: 'lg' },
]);
</script>

<template>
    <Head :title="t('measurements.batches.title')" />
    <div class="kit-page is-full">
        <PageHeader :title="t('measurements.title')" :description="t('measurements.description')" />
        <div class="flex flex-col gap-4">
            <MeasurementTabs active="batches" />
            <Alert tone="info" icon="ph:info" data-testid="batches-note">{{ t('measurements.batches.description') }} {{ t('measurements.no_benchmark') }}</Alert>

            <div class="grid grid-cols-2 gap-3 lg:grid-cols-3" data-testid="batches-stats">
                <StatCard :label="t('measurements.batches.summary.batches')" :value="String(summary.batches)" data-stat="batches" />
                <StatCard :label="t('measurements.batches.summary.waste_missing')" :value="String(summary.waste_missing)" data-stat="waste_missing" />
                <StatCard :label="t('measurements.batches.summary.yield_missing')" :value="String(summary.yield_missing)" data-stat="yield_missing" />
            </div>
            <div class="grid gap-4 lg:grid-cols-2">
                <div class="flex flex-col gap-1" data-testid="waste-figures">
                    <h2 class="type-h6 text-ink">{{ t('measurements.batches.summary.waste') }} (%)</h2>
                    <DescribedFigures :figures="summary.waste" unit="%" :empty-text="t('measurements.batches.empty_description')" />
                </div>
                <div class="flex flex-col gap-1" data-testid="yield-figures">
                    <h2 class="type-h6 text-ink">{{ t('measurements.batches.summary.yield') }} (%)</h2>
                    <DescribedFigures :figures="summary.yield" unit="%" :empty-text="t('measurements.batches.empty_description')" />
                </div>
            </div>

            <ListFilters :query="query" />
            <DataTable
                :columns="columns"
                :rows="list.rows"
                row-key="id"
                :row-href="(row) => row.href"
                :mobile-columns="['batch', 'waste', 'yield']"
                v-model:sort="query.sort.value"
                :busy="query.busy.value"
                :title="t('measurements.batches.title')"
                :count="list.meta.total"
            >
                <template #cell-batch="{ row }"><bdi dir="ltr" class="font-semibold text-ink" :data-batch="row.batch_number">{{ row.batch_number }}</bdi></template>
                <template #cell-formula="{ row }">
                    <span class="flex flex-col"><bdi dir="ltr" class="text-ink">{{ row.formula_code }}</bdi><span class="text-label text-ink-3">{{ row.formula_name }}</span></span>
                </template>
                <template #cell-date="{ row }"><bdi dir="ltr" class="tnum">{{ row.production_date }}</bdi></template>
                <template #cell-waste="{ row }">
                    <span class="flex flex-col" data-col="waste"><bdi v-if="row.waste_pct !== null" dir="ltr" class="tnum">{{ row.waste_pct }}%</bdi><span v-else class="text-label text-ink-3" data-testid="waste-reason">— {{ row.waste_reason }}</span></span>
                </template>
                <template #cell-yield="{ row }">
                    <span class="flex flex-col" data-col="yield"><bdi v-if="row.yield_pct !== null" dir="ltr" class="tnum">{{ row.yield_pct }}%</bdi><span v-else class="text-label text-ink-3" data-testid="yield-reason">— {{ row.yield_reason }}</span></span>
                </template>
                <template #cell-source="{ row }">
                    <span class="flex flex-col text-label text-ink-3">
                        <span>{{ t('enums.measurement_source.batch_record') }}</span>
                        <Badge v-if="row.backfilled" tone="neutral" size="sm">{{ t('measurements.batches.backfilled') }}</Badge>
                        <span v-else>{{ t('measurements.batches.at_close') }}</span>
                    </span>
                </template>
                <template #empty>
                    <EmptyState compact :icon="filtered ? 'ph:funnel-x' : 'ph:factory'" :title="filtered ? t('filters.filtered_empty_title') : t('measurements.batches.empty_title')" :description="filtered ? t('filters.filtered_empty_description') : t('measurements.batches.empty_description')">
                        <template #actions>
                            <Button v-if="filtered" variant="secondary" icon="ph:funnel-x" @click="query.clear()">{{ t('filters.clear_all') }}</Button>
                        </template>
                    </EmptyState>
                </template>
            </DataTable>
            <Pagination v-model:page="query.page.value" v-model:per-page="query.per.value" :total="list.meta.total" :per-page-options="list.schema.perPageOptions" />
        </div>
    </div>
</template>
