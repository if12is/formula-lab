<script setup>
/**
 * The soapformulator.com oil database (E-08): one row per oil, fat, butter, wax or fatty acid with its saponification value, iodine value and the primary
 * document it cites, and how its values stand against the Codex ranges read from the standard (a prompt to review, never a ruling). A value the record does
 * not state is a dash. Nothing here is a calculation input.
 */
import { computed } from 'vue';
import { Badge, DataTable, EmptyState } from '@kit';
import ConfidenceBadge from '../materials/ConfidenceBadge.vue';
import RangeText from './RangeText.vue';
import SoapVerdictBadge from './SoapVerdictBadge.vue';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    list: { type: Object, required: true },
    query: { type: Object, required: true },
    importCommand: { type: String, required: true },
});

const { t } = useI18n();
const filtered = computed(() => props.query.activeCount.value > 0);
const columns = computed(() => [
    { key: 'name', label: t('reference_data.soap.columns.name'), sortable: true },
    { key: 'category', label: t('reference_data.soap.columns.category'), sortable: true, hideBelow: 'md' },
    { key: 'sap', label: t('reference_data.soap.columns.sap'), sortable: true, hideBelow: 'sm' },
    { key: 'iodine', label: t('reference_data.soap.columns.iodine'), sortable: true, hideBelow: 'lg' },
    { key: 'acids', label: t('reference_data.soap.columns.acids'), hideBelow: 'xl' },
    { key: 'codex', label: t('reference_data.soap.columns.codex') },
    { key: 'primary', label: t('reference_data.soap.columns.primary'), hideBelow: 'lg' },
    { key: 'source', label: t('reference_data.soap.columns.source'), hideBelow: 'xl' },
    { key: 'confidence', label: t('reference_data.soap.columns.confidence'), hideBelow: 'xl' },
]);
</script>

<template>
    <DataTable
        :columns="columns"
        :rows="list.rows"
        row-key="id"
        :mobile-columns="['name', 'sap', 'codex']"
        v-model:sort="query.sort.value"
        :busy="query.busy.value"
        :title="t('reference_data.soap.title')"
        :count="list.meta.total"
        data-testid="soap-table"
    >
        <template #cell-name="{ row }">
            <span class="font-semibold" dir="auto">{{ row.name }}</span>
            <Badge v-if="row.removed" tone="warning" class="ms-2">{{ t('reference_data.status.removed') }}</Badge>
            <bdi dir="ltr" class="block font-mono text-label text-ink-3">{{ row.key }}</bdi>
            <span v-if="row.disputed_note || row.not_for_soap_note" class="mt-1 flex flex-wrap gap-1">
                <Badge v-if="row.disputed_note" tone="warning" :title="row.disputed_note">{{ t('reference_data.soap.disputed') }}</Badge>
                <Badge v-if="row.not_for_soap_note" tone="warning" :title="row.not_for_soap_note">{{ t('reference_data.soap.not_for_soap') }}</Badge>
            </span>
        </template>
        <template #cell-category="{ row }"><Badge tone="neutral">{{ row.category_label }}</Badge></template>
        <template #cell-sap="{ row }"><RangeText :min="row.sap.min" :max="row.sap.max" :typical="row.sap.typical" /></template>
        <template #cell-iodine="{ row }"><RangeText :min="row.iodine.min" :max="row.iodine.max" :typical="row.iodine.typical" /></template>
        <template #cell-acids="{ row }">
            <span v-if="row.fatty_acid_count === 0" class="text-ink-3">—</span>
            <span v-else>{{ t('reference_data.soap.acids', { count: row.fatty_acid_count }) }}</span>
        </template>
        <template #cell-codex="{ row }">
            <span v-if="row.verdict === null" class="text-ink-3">—</span>
            <span v-else class="flex flex-col items-start gap-1">
                <SoapVerdictBadge :verdict="row.verdict" :label="row.verdict_label" />
                <span v-for="item in row.comparison.filter((entry) => ['conflict', 'partial'].includes(entry.verdict))" :key="item.property + item.codex?.standard" class="text-label text-ink-2" data-testid="soap-disagreement">
                    <span dir="auto">{{ item.property_label }}</span>:
                    <RangeText :min="item.soap.min" :max="item.soap.max" :typical="item.soap.typical" /> ≠
                    <RangeText :min="item.codex.min" :max="item.codex.max" />
                </span>
            </span>
        </template>
        <template #cell-primary="{ row }">
            <Badge v-if="row.primary.is_codex" tone="info">{{ t('reference_data.soap.primary_codex') }}</Badge>
            <a v-if="row.primary.url" :href="row.primary.url" target="_blank" rel="noopener noreferrer" class="block max-w-xs truncate text-primary-ink underline-offset-2 hover:underline" dir="auto" :title="row.primary.document ?? row.primary.publisher">{{ row.primary.publisher }}</a>
            <span v-else class="block max-w-xs truncate" dir="auto" :title="row.primary.document ?? ''">{{ row.primary.publisher }}</span>
        </template>
        <template #cell-source="{ row }">
            <a :href="row.source_url" target="_blank" rel="noopener noreferrer" class="text-primary-ink underline-offset-2 hover:underline" data-testid="soap-source-link">
                {{ t('reference_data.soap.record_link') }} · <bdi dir="ltr" class="tnum text-label">{{ row.retrieved_on }}</bdi>
            </a>
        </template>
        <template #cell-confidence="{ row }"><ConfidenceBadge :confidence="row.confidence" /></template>
        <template #empty>
            <EmptyState
                compact
                :icon="filtered ? 'ph:funnel-x' : 'ph:flask'"
                :title="filtered ? t('filters.filtered_empty_title') : t('reference_data.soap.blocked_title')"
                :description="filtered ? t('filters.filtered_empty_description') : `${t('reference_data.soap.blocked')} ${importCommand}`"
            />
        </template>
    </DataTable>
</template>
