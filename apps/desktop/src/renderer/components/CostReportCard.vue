<script setup>
/**
 * The cost report of one version: the engine's answer over the local SQLite (same calculation as the server). A gap in the data stops the
 * figure and lists what is missing; nothing is ever shown as zero.
 */
import { computed, ref, watch } from 'vue';
import { Alert, Card, DataTable, EmptyState, Tag, TotalsList } from '@kit';
import { useApi } from '../composables/useApi';
import { useT } from '../composables/useT';

const props = defineProps({ versionId: { type: String, required: true } });
const { t } = useT();
const { call } = useApi();
const result = ref(null);
const noSnapshot = ref(false);

watch(() => props.versionId, async (id) => {
    result.value = null;
    try {
        result.value = await call('costReport', id);
        noSnapshot.value = false;
    } catch {
        noSnapshot.value = true;
    }
}, { immediate: true });

const report = computed(() => result.value?.report ?? null);
const names = computed(() => result.value?.materialNames ?? {});
const columns = computed(() => [
    { key: 'material', label: t('cost.column.material') },
    { key: 'percent', label: t('cost.column.percent'), align: 'end' },
    { key: 'price', label: t('cost.column.price'), align: 'end', hideBelow: 'md' },
    { key: 'contribution', label: t('cost.column.contribution'), align: 'end' },
    { key: 'source', label: t('cost.column.source'), hideBelow: 'lg' },
]);
const rows = computed(() => (report.value?.lines ?? []).map((l, i) => ({
    id: String(i),
    material: names.value[l.materialId] ?? l.materialId,
    percent: l.percentWW,
    price: l.priceEgpPerKg,
    contribution: l.contributionEgpPerKg,
    quoteIndex: l.quoteIndex,
    trace: l.trace,
})));
const sourceOf = (row) => row.trace?.inputs?.map((n) => n.sourceId).find(Boolean) ?? null;
</script>

<template>
    <Card :title="t('cost.title')" :description="t('cost.description')" data-testid="cost-card">
        <EmptyState v-if="noSnapshot" icon="ph:cloud-slash" :title="t('cost.no_snapshot')" />
        <div v-else-if="report" class="flex flex-col gap-4">
            <Alert v-if="!report.ok" tone="warning" :title="t('cost.missing_title')" data-testid="cost-missing">
                <ul class="list-disc ps-5">
                    <li v-for="(m, i) in report.missing" :key="i"><bdi dir="ltr">{{ t('cost.missing_item', { property: m.property, reason: m.reason }) }}</bdi></li>
                </ul>
            </Alert>
            <TotalsList v-if="report.total" :rows="[{ label: t('cost.total'), value: report.total.value, strong: true }]" data-testid="cost-total" />
            <DataTable :columns="columns" :rows="rows" row-key="id" flush>
                <template #cell-percent="{ row }"><bdi dir="ltr">{{ row.percent ?? t('common.none') }}</bdi></template>
                <template #cell-price="{ row }"><bdi dir="ltr">{{ row.price ?? t('common.none') }}</bdi></template>
                <template #cell-contribution="{ row }"><bdi dir="ltr">{{ row.contribution ?? t('common.none') }}</bdi></template>
                <template #cell-source="{ row }"><Tag v-if="sourceOf(row)"><bdi dir="ltr">{{ sourceOf(row) }}</bdi></Tag><template v-else>—</template></template>
            </DataTable>
            <Alert v-if="report.warnings.length" tone="info" :title="t('cost.warnings')">
                <ul class="list-disc ps-5"><li v-for="w in report.warnings" :key="w"><bdi dir="ltr">{{ w }}</bdi></li></ul>
            </Alert>
            <p class="text-sm text-ink-muted">{{ t('cost.hash') }}: <bdi dir="ltr" class="font-mono">{{ report.outputHash.slice(0, 12) }}</bdi></p>
        </div>
    </Card>
</template>
