<script setup>
/**
 * W-03: how long each batch actual-cost calculation took, read from a monotonic clock around the calculation when it ran (never a date taken inside
 * the engine). The summary is the engine's description of the runs in view; it compares them with nothing.
 */
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { Alert, Button, DataTable, EmptyState, PageHeader, Pagination, StatCard } from '@kit';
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
    { key: 'batch', label: t('measurements.timing.columns.batch'), sortable: true },
    { key: 'formula', label: t('measurements.timing.columns.formula'), sortable: true, hideBelow: 'md' },
    { key: 'duration', label: t('measurements.timing.columns.duration'), sortable: true },
    { key: 'lines', label: t('measurements.timing.columns.lines'), hideBelow: 'lg' },
    { key: 'measured_at', label: t('measurements.timing.columns.measured_at'), sortable: true, hideBelow: 'md' },
    { key: 'source', label: t('measurements.timing.columns.source'), hideBelow: 'lg' },
]);
const when = (iso) => new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso));
</script>

<template>
    <Head :title="t('measurements.timing.title')" />
    <div class="kit-page is-full">
        <PageHeader :title="t('measurements.title')" :description="t('measurements.description')" />
        <div class="flex flex-col gap-4">
            <MeasurementTabs active="timing" />
            <Alert tone="info" icon="ph:info" data-testid="timing-note">{{ t('measurements.timing.description') }} {{ t('measurements.no_benchmark') }}</Alert>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3" data-testid="timing-stats">
                <StatCard :label="t('measurements.timing.summary.runs')" :value="String(summary.runs)" data-stat="runs" />
            </div>
            <div class="flex flex-col gap-1" data-testid="duration-figures">
                <h2 class="type-h6 text-ink">{{ t('measurements.timing.summary.duration') }}</h2>
                <DescribedFigures :figures="summary.duration_ms" :unit="t('measurements.timing.unit')" :empty-text="t('measurements.timing.empty_description')" />
            </div>

            <ListFilters :query="query" />
            <DataTable
                :columns="columns"
                :rows="list.rows"
                row-key="id"
                :row-href="(row) => row.href"
                :mobile-columns="['batch', 'duration']"
                v-model:sort="query.sort.value"
                :busy="query.busy.value"
                :title="t('measurements.timing.title')"
                :count="list.meta.total"
            >
                <template #cell-batch="{ row }"><bdi dir="ltr" class="font-semibold text-ink" :data-batch="row.batch_number">{{ row.batch_number }}</bdi></template>
                <template #cell-formula="{ row }">
                    <span class="flex flex-col"><bdi dir="ltr" class="text-ink">{{ row.formula_code }}</bdi><span class="text-label text-ink-3">{{ row.formula_name }}</span></span>
                </template>
                <template #cell-duration="{ row }"><bdi dir="ltr" class="tnum" data-col="duration">{{ row.duration_ms }}</bdi></template>
                <template #cell-lines="{ row }"><bdi dir="ltr" class="tnum">{{ row.lines ?? '—' }}</bdi></template>
                <template #cell-measured_at="{ row }"><bdi dir="ltr" class="tnum">{{ when(row.measured_at) }}</bdi></template>
                <template #cell-source="{ row }">
                    <span class="flex flex-col text-label text-ink-3"><span>{{ t('enums.measurement_source.monotonic_clock') }}</span><bdi dir="ltr" class="font-mono">{{ row.source_hash ? row.source_hash.slice(0, 8) : '—' }}</bdi></span>
                </template>
                <template #empty>
                    <EmptyState compact :icon="filtered ? 'ph:funnel-x' : 'ph:timer'" :title="filtered ? t('filters.filtered_empty_title') : t('measurements.timing.empty_title')" :description="filtered ? t('filters.filtered_empty_description') : t('measurements.timing.empty_description')">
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
