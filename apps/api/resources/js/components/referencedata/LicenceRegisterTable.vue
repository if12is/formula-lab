<script setup>
/**
 * The licence register (E-12): for every dataset the publisher, the licence, whether it is share-alike, whether the data ships beyond the install's own
 * database, the attribution text and whether the licence was really read. An unread licence is "not read" in a warning badge, never a guess. The same
 * entries can be downloaded for the legal review.
 */
import { computed } from 'vue';
import { Badge, Button, Card, DataTable, EmptyState } from '@kit';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    list: { type: Object, required: true },
    query: { type: Object, required: true },
    importCommand: { type: String, required: true },
});

const { t } = useI18n();
const filtered = computed(() => props.query.activeCount.value > 0);
const columns = computed(() => [
    { key: 'source', label: t('reference_data.licences.columns.source'), sortable: true },
    { key: 'status', label: t('reference_data.licences.columns.status'), sortable: true, hideBelow: 'md' },
    { key: 'licence', label: t('reference_data.licences.columns.licence'), sortable: true },
    { key: 'share_alike', label: t('reference_data.licences.columns.share_alike'), hideBelow: 'sm' },
    { key: 'ships', label: t('reference_data.licences.columns.ships'), hideBelow: 'md' },
    { key: 'verified', label: t('reference_data.licences.columns.verified'), hideBelow: 'lg' },
    { key: 'attribution', label: t('reference_data.licences.columns.attribution'), hideBelow: 'xl' },
]);
const exports = [
    { format: 'csv', icon: 'ph:file-csv' },
    { format: 'md', icon: 'ph:file-text' },
    { format: 'json', icon: 'ph:brackets-curly' },
];
// A plain browser navigation, not an Inertia visit: the answer is a file (Content-Disposition: attachment), so the page stays where it is.
const download = (format) => window.location.assign(`/reference-data/licences/export/${format}`);
const STATUS_TONES = { imported: 'success', not_imported: 'neutral', planned: 'info' };
</script>

<template>
    <Card :title="t('reference_data.licences.export_title')" :description="t('reference_data.licences.export_description')" data-testid="licence-export">
        <div class="flex flex-wrap gap-2">
            <Button v-for="item in exports" :key="item.format" variant="secondary" size="sm" :icon="item.icon" :data-testid="`export-${item.format}`" @click="download(item.format)">{{ t(`reference_data.licences.export.${item.format}`) }}</Button>
        </div>
    </Card>

    <DataTable
        :columns="columns"
        :rows="list.rows"
        row-key="key"
        :mobile-columns="['source', 'licence']"
        v-model:sort="query.sort.value"
        :busy="query.busy.value"
        :title="t('reference_data.licences.title')"
        :count="list.meta.total"
        data-testid="licences-table"
    >
        <template #cell-source="{ row }">
            <span class="font-semibold" dir="auto">{{ row.source }}</span>
            <span class="block text-label text-ink-3" dir="auto">{{ row.publisher }}</span>
        </template>
        <template #cell-status="{ row }"><Badge :tone="STATUS_TONES[row.status]">{{ t(`reference_data.licences.status.${row.status}`) }}</Badge></template>
        <template #cell-licence="{ row }">
            <Badge v-if="row.licence" tone="info" mono>{{ row.licence }}</Badge>
            <Badge v-else tone="warning" icon="ph:warning">{{ t('reference_data.licences.not_read') }}</Badge>
        </template>
        <template #cell-share_alike="{ row }">
            <Badge v-if="row.share_alike === null" tone="neutral">{{ t('reference_data.licences.unknown') }}</Badge>
            <Badge v-else :tone="row.share_alike ? 'warning' : 'success'">{{ t(`reference_data.licences.${row.share_alike ? 'yes' : 'no'}`) }}</Badge>
        </template>
        <template #cell-ships="{ row }"><Badge :tone="row.ships_data ? 'warning' : 'neutral'" :title="row.ships_note ?? ''">{{ t(`reference_data.licences.${row.ships_data ? 'yes' : 'no'}`) }}</Badge></template>
        <template #cell-verified="{ row }"><Badge :tone="row.verified ? 'success' : 'warning'">{{ t(`reference_data.licences.${row.verified ? 'yes' : 'no'}`) }}</Badge></template>
        <template #cell-attribution="{ row }"><span class="line-clamp-2 text-label text-ink-2" dir="auto" :title="row.attribution">{{ row.attribution }}</span></template>
        <template #empty>
            <EmptyState compact :icon="filtered ? 'ph:funnel-x' : 'ph:scales'" :title="filtered ? t('filters.filtered_empty_title') : t('reference_data.empty_title')" :description="filtered ? t('filters.filtered_empty_description') : t('reference_data.empty_description', { command: importCommand })" />
        </template>
    </DataTable>
</template>
