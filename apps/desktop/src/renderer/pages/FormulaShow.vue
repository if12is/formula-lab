<script setup>
/** One formula: its versions (immutable once approved), the lines of the chosen version, its engine cost report and weighing sheet. */
import { computed, onMounted, ref } from 'vue';
import { Alert, Badge, Button, Card, DataTable, EmptyState, PageHeader, SegmentedControl } from '@kit';
import CostReportCard from '../components/CostReportCard.vue';
import WeighingCard from '../components/WeighingCard.vue';
import { useApi } from '../composables/useApi';
import { useT } from '../composables/useT';

const props = defineProps({ id: { type: String, required: true } });
const { t } = useT();
const { call } = useApi();
const detail = ref(null);
const missing = ref(false);
const chosen = ref(null);
const names = ref({});

onMounted(async () => {
    detail.value = await call('formula', props.id);
    missing.value = detail.value === null;
    chosen.value = detail.value?.versions[0]?.id ?? null;
    if (detail.value) {
        const lines = detail.value.versions.flatMap((v) => v.lines);
        names.value = Object.fromEntries(lines.map((l) => [l.trade_material_id, l.trade_name]));
    }
});

const version = computed(() => detail.value?.versions.find((v) => v.id === chosen.value) ?? null);
const options = computed(() => (detail.value?.versions ?? []).map((v) => ({ value: v.id, label: t('formula.version', { n: v.version }) })));
const columns = computed(() => [
    { key: 'line_no', label: '#' },
    { key: 'trade_name', label: t('formula.lines.material') },
    { key: 'percent_ww', label: t('formula.lines.percent'), align: 'end' },
    { key: 'phase', label: t('formula.lines.phase'), hideBelow: 'md' },
]);
</script>

<template>
    <div class="kit-page">
        <EmptyState v-if="missing" icon="ph:question" :title="t('formula.not_found')"><template #actions><Button href="/formulas">{{ t('common.back') }}</Button></template></EmptyState>
        <template v-else-if="detail">
            <PageHeader :title="`${detail.formula.code} · ${detail.formula.name}`" :description="detail.formula.product_type">
                <template #actions><Button :href="`/formulas/${id}/version`" icon="ph:git-branch" data-testid="new-version">{{ t('formula.new_version') }}</Button></template>
            </PageHeader>
            <div v-if="version" class="flex flex-col gap-6">
                <div class="flex flex-wrap items-center gap-3">
                    <SegmentedControl v-model="chosen" :options="options" />
                    <Badge :tone="version.status === 'approved' ? 'success' : 'neutral'" data-testid="version-status">{{ t(`formulas.status.${version.status}`) }}</Badge>
                    <span class="text-sm text-ink-muted">{{ t('formula.hash') }}: <bdi dir="ltr" class="font-mono">{{ version.hash.slice(0, 12) }}</bdi></span>
                </div>
                <Alert v-if="version.status === 'approved'" tone="info">{{ t('formula.immutable') }}</Alert>
                <p v-if="version.reason" class="text-sm"><strong>{{ t('formula.reason') }}:</strong> {{ version.reason }}</p>
                <Card :title="t('formula.lines')">
                    <DataTable :columns="columns" :rows="version.lines" row-key="id" flush data-testid="lines-table">
                        <template #cell-phase="{ row }">{{ row.phase ?? '—' }}</template>
                        <template #cell-percent_ww="{ row }"><template v-if="row.is_qs">{{ t('formula.lines.qs') }}</template><bdi v-else dir="ltr">{{ row.percent_ww }}</bdi></template>
                        <template #cell-line_no="{ row }"><bdi dir="ltr">{{ row.line_no }}</bdi></template>
                    </DataTable>
                </Card>
                <CostReportCard :version-id="version.id" />
                <WeighingCard :version-id="version.id" :names="names" />
            </div>
        </template>
    </div>
</template>
