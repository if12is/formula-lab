<script setup>
/**
 * DID list 2023 Part A (E-05): one row per detergent ingredient with the parameters typed in from the list (each with its unit and page; a value
 * that is not a plain number is shown as written). The review badge says whether somebody checked the row against the list.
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
    { key: 'number', label: t('reference_data.did.columns.number'), sortable: true, hideBelow: 'md' },
    { key: 'name', label: t('reference_data.did.columns.name'), sortable: true },
    { key: 'cas', label: t('reference_data.did.columns.cas'), hideBelow: 'md' },
    { key: 'parameters', label: t('reference_data.did.columns.parameters') },
    { key: 'review', label: t('reference_data.did.columns.review'), hideBelow: 'sm' },
    { key: 'confidence', label: t('reference_data.did.columns.confidence'), hideBelow: 'xl' },
]);
const shown = (parameter) => parameter.value ?? parameter.raw ?? '—';
</script>

<template>
    <DataTable
        :columns="columns"
        :rows="list.rows"
        row-key="id"
        :mobile-columns="['name', 'parameters']"
        v-model:sort="query.sort.value"
        :busy="query.busy.value"
        :title="t('reference_data.did.title')"
        :count="list.meta.total"
        data-testid="did-table"
    >
        <template #cell-number="{ row }"><bdi dir="ltr" class="font-mono text-label">{{ row.did_number }}</bdi></template>
        <template #cell-name="{ row }">
            <span class="font-semibold" dir="auto">{{ row.name }}</span>
            <Badge v-if="row.removed" tone="warning" class="ms-2">{{ t('reference_data.status.removed') }}</Badge>
        </template>
        <template #cell-cas="{ row }">
            <span v-if="row.cas.length === 0" class="text-ink-3">—</span>
            <bdi v-else dir="ltr" class="tnum">{{ row.cas.join(' · ') }}</bdi>
        </template>
        <template #cell-parameters="{ row }">
            <span v-if="row.parameters.length === 0" class="text-ink-3">{{ t('reference_data.did.no_parameters') }}</span>
            <span v-else class="flex flex-wrap gap-1">
                <Badge v-for="parameter in row.parameters" :key="parameter.code" tone="neutral" :title="`${parameter.label ?? parameter.code} · ${parameter.page ?? ''}`">
                    <span dir="auto">{{ parameter.label ?? parameter.code }}</span>: <bdi dir="ltr" class="tnum">{{ shown(parameter) }}</bdi><template v-if="parameter.unit"> <bdi dir="ltr">{{ parameter.unit }}</bdi></template>
                </Badge>
            </span>
        </template>
        <template #cell-review="{ row }">
            <Badge :tone="row.review_status === 'reviewed' ? 'success' : 'warning'" :title="row.reviewed_by ?? ''">{{ t(`reference_data.review.${row.review_status}`) }}</Badge>
        </template>
        <template #cell-confidence="{ row }"><ConfidenceBadge :confidence="row.confidence" /></template>
        <template #empty>
            <EmptyState
                compact
                :icon="filtered ? 'ph:funnel-x' : 'ph:drop'"
                :title="filtered ? t('filters.filtered_empty_title') : t('reference_data.did.blocked_title')"
                :description="filtered ? t('filters.filtered_empty_description') : `${t('reference_data.did.blocked')} ${importCommand}`"
            />
        </template>
    </DataTable>
</template>
