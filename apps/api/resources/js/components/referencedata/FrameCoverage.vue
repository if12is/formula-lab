<script setup>
/**
 * Coverage of the UK frame formulations (E-03, the reference M-04 will read): how many formulations of each product category the index lists and how
 * many were read, and which Formula Lab families have a candidate formulation that is stored. Nothing is enforced from here.
 */
import { computed } from 'vue';
import { Alert, Badge, Card, DataTable } from '@kit';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    coverage: { type: Object, required: true },
});

const { t } = useI18n();
const categoryColumns = computed(() => [
    { key: 'category', label: t('reference_data.frame.coverage.category') },
    { key: 'listed', label: t('reference_data.frame.coverage.listed') },
    { key: 'read', label: t('reference_data.frame.coverage.read') },
]);
const familyColumns = computed(() => [
    { key: 'family', label: t('reference_data.frame.coverage.family') },
    { key: 'basis', label: t('reference_data.frame.coverage.basis') },
    { key: 'formulations', label: t('reference_data.frame.coverage.formulations') },
]);
</script>

<template>
    <Card :title="t('reference_data.frame.coverage.title')" :description="t('reference_data.frame.coverage.description')" data-testid="frame-coverage">
        <Alert v-if="!coverage.imported" tone="warning" icon="ph:cloud-slash">{{ t('reference_data.frame.coverage.none') }}</Alert>
        <div v-else class="flex flex-col gap-4">
            <p class="text-body" data-testid="frame-coverage-summary">
                {{ t('reference_data.frame.coverage.summary', { read: coverage.read, listed: coverage.listed, covered: coverage.familiesCovered, total: coverage.familiesTotal }) }}
            </p>
            <DataTable :columns="categoryColumns" :rows="coverage.categories" row-key="code" :mobile-columns="['category', 'read']" :title="t('reference_data.frame.coverage.categories_title')" data-testid="frame-coverage-categories">
                <template #cell-category="{ row }"><bdi dir="ltr" class="font-mono text-label">{{ row.code }}</bdi> <span dir="auto">{{ row.name }}</span></template>
                <template #cell-listed="{ row }"><bdi dir="ltr" class="tnum">{{ row.listed }}</bdi></template>
                <template #cell-read="{ row }">
                    <Badge :tone="row.read === 0 ? 'neutral' : row.read === row.listed ? 'success' : 'warning'"><bdi dir="ltr" class="tnum">{{ row.read }}</bdi></Badge>
                </template>
            </DataTable>
            <DataTable :columns="familyColumns" :rows="coverage.families" row-key="code" :mobile-columns="['family', 'formulations']" :title="t('reference_data.frame.coverage.families_title')" data-testid="frame-coverage-families">
                <template #cell-family="{ row }"><span class="font-semibold" dir="auto">{{ row.name }}</span></template>
                <template #cell-basis="{ row }"><Badge :tone="row.basis === 'named' ? 'info' : 'neutral'">{{ t(`reference_data.frame.coverage.basis_${row.basis}`) }}</Badge></template>
                <template #cell-formulations="{ row }">
                    <span class="flex flex-wrap gap-1">
                        <Badge v-for="formulation in row.formulations" :key="formulation.code" :tone="formulation.stored ? 'success' : 'warning'" mono :title="formulation.stored ? t('reference_data.frame.coverage.stored') : t('reference_data.frame.coverage.not_stored')"><bdi dir="ltr">{{ formulation.code }}</bdi></Badge>
                    </span>
                </template>
            </DataTable>
        </div>
    </Card>
</template>
