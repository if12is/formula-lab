<script setup>
/** The run history of the etl commands (V-03), newest first, with what the scheduler runs and when. A skipped run is shown as skipped, never as a success. */
import { computed } from 'vue';
import { Alert, Badge, Card, DataTable, EmptyState } from '@kit';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    list: { type: Object, required: true },
    query: { type: Object, required: true },
    schedule: { type: Array, required: true },
    importCommand: { type: String, required: true },
});

const { t } = useI18n();
const filtered = computed(() => props.query.activeCount.value > 0);
const TONES = { succeeded: 'success', failed: 'danger', skipped: 'warning' };
const ICONS = { succeeded: 'ph:check-circle', failed: 'ph:x-circle', skipped: 'ph:skip-forward' };
const columns = computed(() => [
    { key: 'started', label: t('reference_data.runs.columns.started'), sortable: true },
    { key: 'job', label: t('reference_data.runs.columns.job'), sortable: true },
    { key: 'trigger', label: t('reference_data.runs.columns.trigger'), hideBelow: 'md' },
    { key: 'status', label: t('reference_data.runs.columns.status'), sortable: true },
    { key: 'duration', label: t('reference_data.runs.columns.duration'), sortable: true, hideBelow: 'lg' },
    { key: 'result', label: t('reference_data.runs.columns.result'), hideBelow: 'sm' },
]);

const when = (item) => (item.frequency === 'weekly'
    ? t('reference_data.runs.schedule_weekly', { day: t(`reference_data.runs.days.${item.day}`), at: item.at })
    : t('reference_data.runs.schedule_daily', { at: item.at }));
</script>

<template>
    <Card :title="t('reference_data.runs.schedule_title')" data-testid="etl-schedule">
        <ul class="flex flex-col gap-2">
            <li v-for="item in schedule" :key="item.job" class="flex flex-wrap items-baseline gap-x-3 gap-y-1" :data-testid="`schedule-${item.job}`">
                <span class="font-semibold" dir="auto">{{ item.label }}</span>
                <bdi dir="auto" class="text-ink-2">{{ when(item) }}</bdi>
                <span class="text-label text-ink-3" dir="auto">{{ t('reference_data.runs.schedule_limit', { hours: item.max_age_hours }) }}</span>
            </li>
        </ul>
    </Card>

    <DataTable
        :columns="columns"
        :rows="list.rows"
        row-key="id"
        :mobile-columns="['started', 'job', 'status']"
        v-model:sort="query.sort.value"
        :busy="query.busy.value"
        :title="t('reference_data.runs.title')"
        :count="list.meta.total"
        data-testid="runs-table"
    >
        <template #cell-started="{ row }"><bdi dir="ltr" class="tnum">{{ row.started_at }}</bdi></template>
        <template #cell-job="{ row }"><span dir="auto">{{ row.job_label }}</span></template>
        <template #cell-trigger="{ row }"><Badge tone="neutral">{{ row.trigger_label }}</Badge></template>
        <template #cell-status="{ row }"><Badge :tone="TONES[row.status]" :icon="ICONS[row.status]" :data-testid="`run-status-${row.status}`">{{ row.status_label }}</Badge></template>
        <template #cell-duration="{ row }"><bdi dir="ltr" class="tnum">{{ t('reference_data.runs.duration_ms', { ms: row.duration_ms }) }}</bdi></template>
        <template #cell-result="{ row }">
            <span v-if="row.failure_reason" class="text-danger-ink" dir="auto">{{ row.failure_reason }}</span>
            <span v-else-if="row.skipped" class="text-ink-2" dir="auto">{{ t(`reference_data.runs.skipped.${row.skipped}`) }}</span>
            <span v-else-if="row.datasets > 0" class="text-ink-2" dir="auto"><bdi dir="ltr" class="tnum">{{ t('reference_data.runs.datasets_line', { datasets: row.datasets, new: row.rows_new, changed: row.rows_changed, removed: row.rows_removed }) }}</bdi></span>
            <span v-else class="text-ink-3">{{ t('reference_data.runs.no_work') }}</span>
        </template>
        <template #empty>
            <EmptyState compact :icon="filtered ? 'ph:funnel-x' : 'ph:clock-counter-clockwise'" :title="filtered ? t('filters.filtered_empty_title') : t('reference_data.empty_title')" :description="filtered ? t('filters.filtered_empty_description') : t('reference_data.empty_description', { command: importCommand })" />
        </template>
    </DataTable>
</template>
