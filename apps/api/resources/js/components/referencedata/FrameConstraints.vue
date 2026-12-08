<script setup>
/**
 * Frame-formulation constraints per product type (M-04, reference only): for cream, lotion, gel and butter, the ingredient-class limits of each UK frame
 * formulation the type could be held against, exactly as stored. A candidate that was not imported says so; a limit that is not a number shows its text.
 * This is a notification frame, not a safety or regulatory pass/fail, and nothing is enforced from here.
 */
import { computed } from 'vue';
import { Alert, Badge, Card, DataTable } from '@kit';
import { useI18n } from '../../composables/useI18n';

defineProps({
    constraints: { type: Array, required: true },
});

const { t } = useI18n();
const columns = computed(() => [
    { key: 'ingredient', label: t('reference_data.frame.constraints.ingredient') },
    { key: 'limit', label: t('reference_data.frame.constraints.limit') },
]);
</script>

<template>
    <Card :title="t('reference_data.frame.constraints.title')" :description="t('reference_data.frame.constraints.description')" data-testid="frame-constraints">
        <div class="flex flex-col gap-6">
            <section v-for="type in constraints" :key="type.type" class="flex flex-col gap-3" :data-testid="`frame-constraint-${type.type}`">
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="text-title font-semibold">{{ t(`reference_data.frame.constraints.types.${type.type}`) }}</h3>
                    <Badge :tone="type.basis === 'named' ? 'info' : 'neutral'">{{ t(`reference_data.frame.coverage.basis_${type.basis}`) }}</Badge>
                    <Badge :tone="type.complete ? 'success' : 'warning'">{{ type.complete ? t('reference_data.frame.constraints.complete') : t('reference_data.frame.constraints.incomplete') }}</Badge>
                </div>
                <div v-for="formulation in type.formulations" :key="formulation.code" class="flex flex-col gap-2">
                    <p class="text-body">
                        <Badge mono tone="info"><bdi dir="ltr">{{ formulation.code }}</bdi></Badge>
                        <span v-if="formulation.name" dir="auto"> {{ formulation.name }}</span>
                    </p>
                    <Alert v-if="!formulation.stored" tone="warning" icon="ph:cloud-slash" :data-testid="`frame-missing-${type.type}-${formulation.code}`">{{ t('reference_data.frame.constraints.missing', { code: formulation.code }) }}</Alert>
                    <DataTable v-else :columns="columns" :rows="formulation.limits" row-key="ingredient" :mobile-columns="['ingredient', 'limit']" :title="formulation.code">
                        <template #cell-ingredient="{ row }"><span dir="auto">{{ row.ingredient }}</span></template>
                        <template #cell-limit="{ row }">
                            <bdi v-if="row.kind === 'max' && row.max_percent !== null" dir="ltr" class="tnum">{{ t('reference_data.frame.constraints.max', { value: row.max_percent }) }}</bdi>
                            <span v-else-if="row.kind === 'balance'">{{ t('reference_data.frame.constraints.balance') }}</span>
                            <span v-else dir="auto">{{ row.max_raw ?? t('reference_data.frame.constraints.unreadable') }}</span>
                        </template>
                    </DataTable>
                </div>
            </section>
        </div>
    </Card>
</template>
