<script setup>
/**
 * Q-06: the actual cost of every closed batch against the calculated cost. Search, product / production date / variance direction / has-gaps
 * filters and sort live in the URL. A row opens the batch with its price sources and calculation. A batch with no record or with gaps shows
 * no figure (never a zero), and the variance carries no verdict while the owner has not set a threshold.
 */
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { Alert, Badge, Button, DataTable, EmptyState, PageHeader, Pagination } from '@kit';
import ListFilters from '../../../components/list/ListFilters.vue';
import Num from '../../../components/Num.vue';
import VarianceFigure from '../../../components/production/VarianceFigure.vue';
import { useI18n } from '../../../composables/useI18n';
import { useListQuery } from '../../../composables/useListQuery';

const props = defineProps({
    list: { type: Object, required: true },
    settings: { type: Object, required: true },
});

const { t } = useI18n();
const query = useListQuery(props.list.schema);

const columns = computed(() => [
    { key: 'batch', label: t('production.batch_costs.columns.batch'), sortable: true },
    { key: 'formula', label: t('production.batch_costs.columns.formula'), sortable: true, hideBelow: 'md' },
    { key: 'date', label: t('production.batch_costs.columns.date'), sortable: true, hideBelow: 'md' },
    { key: 'per_unit', label: t('production.batch_costs.columns.per_unit'), sortable: true },
    { key: 'calculated', label: t('production.batch_costs.columns.calculated'), hideBelow: 'lg' },
    { key: 'variance', label: t('production.batch_costs.columns.variance'), sortable: true },
    { key: 'state', label: t('production.batch_costs.columns.state'), hideBelow: 'md' },
]);

const filtered = computed(() => query.activeCount.value > 0);
const stateOf = (row) => (!row.recorded ? 'not_recorded' : row.complete ? 'complete' : 'gaps');
const STATE_TONES = { not_recorded: 'neutral', gaps: 'warning', complete: 'success' };
</script>

<template>
    <Head :title="t('production.batch_costs.title')" />
    <div class="kit-page is-full">
        <PageHeader :title="t('production.batch_costs.title')" :description="t('production.batch_costs.description')" />

        <div class="flex flex-col gap-4">
            <Alert v-if="settings.threshold_pct === null" tone="warning" icon="ph:warning" data-testid="threshold-not-set">{{ t('production.batch_costs.threshold_not_set') }}</Alert>
            <Alert v-else tone="info" icon="ph:info" data-testid="threshold-set">{{ t('production.batch_costs.threshold_is', { pct: settings.threshold_pct }) }}</Alert>

            <ListFilters :query="query" />

            <DataTable
                :columns="columns"
                :rows="list.rows"
                row-key="id"
                :row-href="(row) => row.href"
                :mobile-columns="['batch', 'per_unit', 'variance']"
                v-model:sort="query.sort.value"
                :busy="query.busy.value"
                :title="t('production.batch_costs.title')"
                :count="list.meta.total"
            >
                <template #cell-batch="{ row }"><bdi dir="ltr" class="font-semibold text-ink" :data-batch="row.batch_number">{{ row.batch_number }}</bdi></template>
                <template #cell-formula="{ row }">
                    <span class="flex flex-col"><bdi dir="ltr" class="text-ink">{{ row.formula_code }}</bdi><span class="text-label text-ink-3">{{ row.formula_name }}</span></span>
                </template>
                <template #cell-date="{ row }"><bdi dir="ltr" class="tnum">{{ row.production_date }}</bdi></template>
                <template #cell-per_unit="{ row }"><Num :value="row.per_unit_cost" :decimals="4" reason-key="production.batch_costs.states.not_recorded" /></template>
                <template #cell-calculated="{ row }"><Num :value="row.calculated_unit_cost" :decimals="4" reason-key="production.actual_cost.method_no_approval" /></template>
                <template #cell-variance="{ row }"><VarianceFigure :amount="row.variance_amount" :pct="row.variance_pct" :direction="row.variance_direction" :verdict="row.verdict" :decimals="4" /></template>
                <template #cell-state="{ row }"><Badge :tone="STATE_TONES[stateOf(row)]" dot size="sm" :data-state="stateOf(row)">{{ t(`production.batch_costs.states.${stateOf(row)}`) }}</Badge></template>
                <template #empty>
                    <EmptyState
                        compact
                        :icon="filtered ? 'ph:funnel-x' : 'ph:chart-line-up'"
                        :title="filtered ? t('filters.filtered_empty_title') : t('production.batch_costs.empty_title')"
                        :description="filtered ? t('filters.filtered_empty_description') : t('production.batch_costs.empty_description')"
                    >
                        <template #actions>
                            <Button v-if="filtered" variant="secondary" icon="ph:funnel-x" @click="query.clear()">{{ t('filters.clear_all') }}</Button>
                        </template>
                    </EmptyState>
                </template>
            </DataTable>

            <Pagination
                v-model:page="query.page.value"
                v-model:per-page="query.per.value"
                :total="list.meta.total"
                :per-page-options="list.schema.perPageOptions"
            />
        </div>
    </div>
</template>
