<script setup>
/** The weighing sheet of one version for a batch size. The balance resolution is required input; nothing is assumed. */
import { computed, ref } from 'vue';
import { Alert, Button, Card, DataTable, FormField, Input, TotalsList } from '@kit';
import { useApi } from '../composables/useApi';
import { useT } from '../composables/useT';

const props = defineProps({ versionId: { type: String, required: true }, names: { type: Object, default: () => ({}) } });
const { t } = useT();
const { call } = useApi();
const batchKg = ref('');
const resolutionG = ref('');
const sheet = ref(null);

async function run() {
    sheet.value = await call('weighing', props.versionId, batchKg.value, resolutionG.value);
}

const columns = computed(() => [
    { key: 'order', label: t('weighing.column.order') },
    { key: 'material', label: t('weighing.column.material') },
    { key: 'weighG', label: t('weighing.column.weigh'), align: 'end' },
    { key: 'exactG', label: t('weighing.column.exact'), align: 'end', hideBelow: 'md' },
]);
const rows = computed(() => (sheet.value?.ok ? sheet.value.value.lines.map((l) => ({ ...l, id: l.lineNo, material: props.names[l.materialId] ?? l.materialId })) : []));
</script>

<template>
    <Card :title="t('weighing.title')" :description="t('weighing.description')" data-testid="weighing-card">
        <div class="flex flex-col gap-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField :label="t('weighing.batch')"><Input v-model="batchKg" dir="ltr" inputmode="decimal" data-testid="batch-kg" /></FormField>
                <FormField :label="t('weighing.resolution')" :hint="t('weighing.resolution_hint')"><Input v-model="resolutionG" dir="ltr" inputmode="decimal" data-testid="resolution-g" /></FormField>
            </div>
            <Button class="self-start" icon="ph:scales" data-testid="weigh" @click="run">{{ t('weighing.run') }}</Button>
            <Alert v-if="sheet && !sheet.ok" tone="warning" data-testid="weighing-missing">
                <ul class="list-disc ps-5"><li v-for="(m, i) in sheet.missing" :key="i"><bdi dir="ltr">{{ t('weighing.missing', { reason: m.reason }) }}</bdi></li></ul>
            </Alert>
            <template v-if="sheet?.ok">
                <DataTable :columns="columns" :rows="rows" row-key="id" flush data-testid="weighing-table">
                    <template #cell-weighG="{ row }"><bdi dir="ltr">{{ row.weighG }}</bdi></template>
                    <template #cell-exactG="{ row }"><bdi dir="ltr">{{ row.exactG }}</bdi></template>
                </DataTable>
                <TotalsList :rows="[{ label: t('weighing.total'), value: sheet.value.totalWeighG, strong: true }]" />
            </template>
        </div>
    </Card>
</template>
