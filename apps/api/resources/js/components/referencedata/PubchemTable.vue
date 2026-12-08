<script setup>
/**
 * PubChem properties of the base substances (E-04): one row per CAS number with the compound PubChem identified (formula, molecular weight, name, CID),
 * the outcome of the lookup and whether it filled an empty value of our own substance. A reference to compare with: it never changes our values by itself.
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
const tones = { found: 'success', not_found: 'neutral', ambiguous: 'warning', unverified: 'warning' };
const columns = computed(() => [
    { key: 'cas', label: t('reference_data.pubchem.columns.cas'), sortable: true },
    { key: 'name', label: t('reference_data.pubchem.columns.name'), sortable: true },
    { key: 'formula', label: t('reference_data.pubchem.columns.formula'), hideBelow: 'sm' },
    { key: 'weight', label: t('reference_data.pubchem.columns.weight'), sortable: true, align: 'end', hideBelow: 'sm' },
    { key: 'status', label: t('reference_data.pubchem.columns.status') },
    { key: 'applied', label: t('reference_data.pubchem.columns.applied'), hideBelow: 'xl' },
    { key: 'source', label: t('reference_data.pubchem.columns.source'), hideBelow: 'md' },
    { key: 'confidence', label: t('reference_data.pubchem.columns.confidence'), hideBelow: 'xl' },
]);
</script>

<template>
    <DataTable
        :columns="columns"
        :rows="list.rows"
        row-key="id"
        :mobile-columns="['cas', 'name', 'status']"
        v-model:sort="query.sort.value"
        :busy="query.busy.value"
        :title="t('reference_data.pubchem.title')"
        :count="list.meta.total"
        data-testid="pubchem-table"
    >
        <template #cell-cas="{ row }"><bdi dir="ltr" class="font-mono text-label">{{ row.cas }}</bdi></template>
        <template #cell-name="{ row }">
            <span class="font-semibold" dir="auto" :title="row.iupac_name ?? ''">{{ row.title ?? '—' }}</span>
            <Badge v-if="row.removed" tone="warning" class="ms-2">{{ t('reference_data.status.removed') }}</Badge>
            <p v-if="row.candidates.length > 0" class="text-label text-ink-3" :title="t('reference_data.pubchem.candidates')" data-testid="pubchem-candidates">
                <bdi v-for="candidate in row.candidates" :key="candidate.cid" dir="ltr" class="me-2 inline-block">{{ t('reference_data.pubchem.cid', { cid: candidate.cid }) }}</bdi>
            </p>
        </template>
        <template #cell-formula="{ row }"><bdi dir="ltr" class="font-mono text-label">{{ row.formula ?? '—' }}</bdi></template>
        <template #cell-weight="{ row }"><bdi dir="ltr" class="tnum">{{ row.weight ?? '—' }}</bdi></template>
        <template #cell-status="{ row }"><Badge :tone="tones[row.status] ?? 'neutral'">{{ row.status_label }}</Badge></template>
        <template #cell-applied="{ row }">
            <span v-if="row.applied_fields.length === 0" class="text-ink-3">—</span>
            <span v-else class="flex flex-wrap gap-1"><Badge v-for="field in row.applied_fields" :key="field" tone="info" mono>{{ field }}</Badge></span>
        </template>
        <template #cell-source="{ row }">
            <a :href="row.source_url" target="_blank" rel="noopener noreferrer" class="text-primary-ink underline-offset-2 hover:underline" data-testid="pubchem-source-link">
                {{ row.cid === null ? t('reference_data.pubchem.lookup_link') : t('reference_data.pubchem.source_link') }}<template v-if="row.cid !== null"> <bdi dir="ltr" class="tnum text-label">{{ row.cid }}</bdi></template> · <bdi dir="ltr" class="tnum text-label">{{ row.retrieved_on }}</bdi>
            </a>
        </template>
        <template #cell-confidence="{ row }"><ConfidenceBadge :confidence="row.confidence" /></template>
        <template #empty>
            <EmptyState
                compact
                :icon="filtered ? 'ph:funnel-x' : 'ph:flask'"
                :title="filtered ? t('filters.filtered_empty_title') : t('reference_data.pubchem.blocked_title')"
                :description="filtered ? t('filters.filtered_empty_description') : `${t('reference_data.pubchem.blocked')} ${importCommand}`"
            />
        </template>
    </DataTable>
</template>
