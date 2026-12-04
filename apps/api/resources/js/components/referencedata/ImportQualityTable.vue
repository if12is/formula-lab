<script setup>
/** Every import with its quality report (E-11): counts, conflicts and whether it needs attention; a row opens the full report. */
import { computed, ref } from 'vue';
import { Badge, DataTable, EmptyState } from '@kit';
import ImportQualityDrawer from './ImportQualityDrawer.vue';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    list: { type: Object, required: true },
    query: { type: Object, required: true },
    importCommand: { type: String, required: true },
});

const { t } = useI18n();
const drawerOpen = ref(false);
const selected = ref(null);
const filtered = computed(() => props.query.activeCount.value > 0);
const columns = computed(() => [
    { key: 'dataset', label: t('reference_data.quality.columns.dataset'), sortable: true },
    { key: 'imported', label: t('reference_data.quality.columns.imported'), sortable: true, hideBelow: 'sm' },
    { key: 'counts', label: t('reference_data.quality.columns.counts'), hideBelow: 'md' },
    { key: 'conflicts', label: t('reference_data.quality.columns.conflicts'), hideBelow: 'sm' },
    { key: 'status', label: t('reference_data.quality.columns.status') },
]);

function open(row) {
    selected.value = row;
    drawerOpen.value = true;
}
</script>

<template>
    <DataTable
        :columns="columns"
        :rows="list.rows"
        row-key="id"
        :mobile-columns="['dataset', 'status']"
        v-model:sort="query.sort.value"
        :busy="query.busy.value"
        :title="t('reference_data.quality.title')"
        :count="list.meta.total"
        data-testid="quality-table"
        @row-click="open"
    >
        <template #cell-dataset="{ row }">
            <button type="button" class="text-start font-semibold text-primary-ink underline-offset-2 hover:underline" dir="auto" data-testid="open-row" @click.stop="open(row)">{{ row.label }}</button>
            <span class="block text-label text-ink-3" dir="auto">{{ row.version ?? '—' }}</span>
        </template>
        <template #cell-imported="{ row }"><bdi dir="ltr" class="tnum">{{ row.imported_at }}</bdi></template>
        <template #cell-counts="{ row }"><span class="text-label text-ink-2" dir="auto"><bdi dir="ltr" class="tnum">{{ t('reference_data.quality.counts', row.counts) }}</bdi></span></template>
        <template #cell-conflicts="{ row }">
            <span v-if="row.quality === null" class="text-ink-3">—</span>
            <Badge v-else :tone="row.quality.conflicts.count > 0 ? 'warning' : 'success'"><bdi dir="ltr" class="tnum">{{ row.quality.conflicts.count }}</bdi></Badge>
        </template>
        <template #cell-status="{ row }">
            <Badge v-if="row.quality === null" tone="neutral">{{ t('reference_data.quality.status_none') }}</Badge>
            <Badge v-else :tone="row.quality.needs_attention ? 'warning' : 'success'" :icon="row.quality.needs_attention ? 'ph:warning' : 'ph:check-circle'">{{ row.quality.needs_attention ? t('reference_data.quality.status_attention') : t('reference_data.quality.status_clean') }}</Badge>
        </template>
        <template #empty>
            <EmptyState compact :icon="filtered ? 'ph:funnel-x' : 'ph:clipboard-text'" :title="filtered ? t('filters.filtered_empty_title') : t('reference_data.empty_title')" :description="filtered ? t('filters.filtered_empty_description') : t('reference_data.empty_description', { command: importCommand })" />
        </template>
    </DataTable>
    <ImportQualityDrawer v-model:open="drawerOpen" :item="selected" />
</template>
