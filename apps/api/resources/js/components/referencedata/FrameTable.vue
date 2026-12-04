<script setup>
/**
 * UK frame formulations (E-03): one row per ingredient class of a formulation with its maximum concentration exactly as the page printed it. A
 * "to 100" row is the balance of the formula; a cell that is not a number is shown as printed with a warning (its numeric value stays empty).
 * The basis is the one the page's column header states ("w/w"), a dash when it states none. Every row links to the page it was read from.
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
const filtered = computed(() => props.query.activeCount.value > 0);
const columns = computed(() => [
    { key: 'formulation', label: t('reference_data.frame.columns.formulation'), sortable: true },
    { key: 'ingredient', label: t('reference_data.frame.columns.ingredient'), sortable: true },
    { key: 'max', label: t('reference_data.frame.columns.max'), sortable: true },
    { key: 'basis', label: t('reference_data.frame.columns.basis'), hideBelow: 'sm' },
    { key: 'source', label: t('reference_data.frame.columns.source'), hideBelow: 'lg' },
    { key: 'confidence', label: t('reference_data.frame.columns.confidence'), hideBelow: 'xl' },
]);
</script>

<template>
    <DataTable
        :columns="columns"
        :rows="list.rows"
        row-key="id"
        :mobile-columns="['ingredient', 'max']"
        v-model:sort="query.sort.value"
        :busy="query.busy.value"
        :title="t('reference_data.frame.title')"
        :count="list.meta.total"
        data-testid="frame-table"
    >
        <template #cell-formulation="{ row }">
            <span class="flex flex-wrap items-baseline gap-x-2">
                <bdi dir="ltr" class="font-mono text-label">{{ row.formulation_code }}</bdi>
                <span class="text-ink-2" dir="auto">{{ row.formulation_name }}</span>
            </span>
        </template>
        <template #cell-ingredient="{ row }">
            <span class="font-semibold" dir="auto">{{ row.ingredient }}</span>
            <Badge v-if="row.removed" tone="warning" class="ms-2">{{ t('reference_data.status.removed') }}</Badge>
            <span v-if="row.examples" class="block text-label text-ink-3" dir="auto">{{ row.examples }}</span>
        </template>
        <template #cell-max="{ row }">
            <span v-if="row.kind === 'max'" class="whitespace-nowrap"><bdi dir="ltr" class="tnum font-semibold">{{ row.max }}</bdi> <span class="text-ink-3">%</span></span>
            <Badge v-else-if="row.kind === 'balance'" tone="neutral" :title="t('reference_data.frame.balance_hint')"><bdi dir="ltr">{{ row.max_raw }}</bdi></Badge>
            <Badge v-else tone="warning" :title="t('reference_data.frame.unreadable_hint')"><bdi dir="ltr">{{ row.max_raw }}</bdi></Badge>
        </template>
        <template #cell-basis="{ row }">
            <Badge v-if="row.basis" tone="info" mono :title="row.max_header">{{ row.basis }}</Badge>
            <span v-else class="text-ink-3" :title="t('reference_data.frame.basis_not_stated')">—</span>
        </template>
        <template #cell-source="{ row }">
            <a :href="row.source_url" target="_blank" rel="noopener noreferrer" class="text-primary-ink underline-offset-2 hover:underline" data-testid="frame-source-link"><bdi dir="ltr" class="text-label">{{ row.formulation_code }}</bdi> · <bdi dir="ltr" class="tnum text-label">{{ row.retrieved_on }}</bdi></a>
        </template>
        <template #cell-confidence="{ row }"><ConfidenceBadge :confidence="row.confidence" /></template>
        <template #empty>
            <EmptyState
                compact
                :icon="filtered ? 'ph:funnel-x' : 'ph:drop'"
                :title="filtered ? t('filters.filtered_empty_title') : t('reference_data.frame.empty_title')"
                :description="filtered ? t('filters.filtered_empty_description') : `${t('reference_data.frame.empty')} ${importCommand}`"
            />
        </template>
    </DataTable>
</template>
