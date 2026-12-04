<script setup>
/**
 * Codex CXS 210 / 211 ranges (E-02): one row per oil and property (SAP, relative density, iodine value, one fatty acid), as typed in from the
 * standard. Each row carries its source page, its confidence and whether somebody checked it against the standard. A range nobody could read is
 * a dash, never a zero. When nothing has been extracted the empty state says why and how to import.
 */
import { computed } from 'vue';
import { Badge, DataTable, EmptyState } from '@kit';
import ConfidenceBadge from '../materials/ConfidenceBadge.vue';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    list: { type: Object, required: true },
    query: { type: Object, required: true },
    importCommand: { type: String, required: true },
});

const { t } = useI18n();
const standardCode = (standard) => standard.toUpperCase().replace('_', ' ');
const filtered = computed(() => props.query.activeCount.value > 0);
const columns = computed(() => [
    { key: 'standard', label: t('reference_data.codex.columns.standard'), sortable: true, hideBelow: 'md' },
    { key: 'oil', label: t('reference_data.codex.columns.oil'), sortable: true },
    { key: 'property', label: t('reference_data.codex.columns.property'), sortable: true, hideBelow: 'sm' },
    { key: 'range', label: t('reference_data.codex.columns.range') },
    { key: 'unit', label: t('reference_data.codex.columns.unit'), hideBelow: 'lg' },
    { key: 'source', label: t('reference_data.codex.columns.source'), hideBelow: 'lg' },
    { key: 'review', label: t('reference_data.codex.columns.review'), hideBelow: 'sm' },
    { key: 'confidence', label: t('reference_data.codex.columns.confidence'), hideBelow: 'xl' },
]);
</script>

<template>
    <DataTable
        :columns="columns"
        :rows="list.rows"
        row-key="id"
        :mobile-columns="['oil', 'range']"
        v-model:sort="query.sort.value"
        :busy="query.busy.value"
        :title="t('reference_data.codex.title')"
        :count="list.meta.total"
        data-testid="codex-table"
    >
        <template #cell-standard="{ row }"><Badge tone="neutral" mono>{{ standardCode(row.standard) }}</Badge></template>
        <template #cell-oil="{ row }">
            <span class="font-semibold" dir="auto">{{ row.oil_name }}</span>
            <Badge v-if="row.removed" tone="warning" class="ms-2">{{ t('reference_data.status.removed') }}</Badge>
            <span class="block text-label text-ink-3 sm:hidden">{{ row.property_label }}</span>
        </template>
        <template #cell-property="{ row }"><span dir="auto">{{ row.property_label }}</span></template>
        <template #cell-range="{ row }">
            <span v-if="row.min !== null && row.max !== null" class="whitespace-nowrap"><bdi dir="ltr" class="tnum font-semibold">{{ row.min }}</bdi> {{ t('reference_data.codex.range_to') }} <bdi dir="ltr" class="tnum font-semibold">{{ row.max }}</bdi></span>
            <span v-else-if="row.min !== null">{{ t('reference_data.codex.min_only', { min: row.min }) }}</span>
            <span v-else-if="row.max !== null">{{ t('reference_data.codex.max_only', { max: row.max }) }}</span>
            <span v-else class="text-ink-3" :title="row.raw_text ?? ''">—<bdi v-if="row.raw_text" dir="auto" class="ms-1 text-label">({{ row.raw_text }})</bdi></span>
        </template>
        <template #cell-unit="{ row }"><span class="text-ink-2" dir="auto">{{ row.unit ?? '—' }}</span></template>
        <template #cell-source="{ row }">
            <a v-if="row.source_url.startsWith('http')" :href="row.source_url" target="_blank" rel="noopener noreferrer" class="text-primary-ink underline underline-offset-2"><bdi dir="ltr">{{ row.source_page }}</bdi></a>
            <bdi v-else dir="ltr">{{ row.source_page }}</bdi>
        </template>
        <template #cell-review="{ row }">
            <Badge :tone="row.review_status === 'reviewed' ? 'success' : 'warning'" :title="row.reviewed_by ?? ''">{{ t(`reference_data.review.${row.review_status}`) }}</Badge>
        </template>
        <template #cell-confidence="{ row }"><ConfidenceBadge :confidence="row.confidence" /></template>
        <template #empty>
            <EmptyState
                compact
                :icon="filtered ? 'ph:funnel-x' : 'ph:flask'"
                :title="filtered ? t('filters.filtered_empty_title') : t('reference_data.codex.blocked_title')"
                :description="filtered ? t('filters.filtered_empty_description') : `${t('reference_data.codex.blocked')} ${importCommand}`"
            />
        </template>
    </DataTable>
</template>
