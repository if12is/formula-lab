<script setup>
/**
 * W-03: the cost per kg of every optimizer-made draft before and after the optimizer, recorded when the draft was saved (both from the engine's cost
 * report at the stored quote prices), with the engine's difference and a description of the changes in view. A draft whose "before" could not be
 * measured shows why, never a comparison against zero. Cost data: a role without the cost group gets a 403 here (U-07). No benchmark, no target.
 */
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { Alert, Badge, Button, DataTable, EmptyState, PageHeader, Pagination, StatCard } from '@kit';
import ListFilters from '../../components/list/ListFilters.vue';
import DescribedFigures from '../../components/quality/DescribedFigures.vue';
import MeasurementTabs from '../../components/quality/MeasurementTabs.vue';
import Num from '../../components/Num.vue';
import { useI18n } from '../../composables/useI18n';
import { useListQuery } from '../../composables/useListQuery';

const props = defineProps({
    list: { type: Object, required: true },
    summary: { type: Object, required: true },
});

const { t } = useI18n();
const query = useListQuery(props.list.schema);
const filtered = computed(() => query.activeCount.value > 0);

const columns = computed(() => [
    { key: 'formula', label: t('measurements.optimizer.columns.formula'), sortable: true },
    { key: 'tier', label: t('measurements.optimizer.columns.tier'), sortable: true, hideBelow: 'md' },
    { key: 'before', label: t('measurements.optimizer.columns.before'), sortable: true },
    { key: 'after', label: t('measurements.optimizer.columns.after'), sortable: true },
    { key: 'delta', label: t('measurements.optimizer.columns.delta') },
    { key: 'measured_at', label: t('measurements.optimizer.columns.measured_at'), sortable: true, hideBelow: 'lg' },
    { key: 'sources', label: t('measurements.optimizer.columns.sources'), hideBelow: 'lg' },
]);
const TONES = { lower: 'success', same: 'neutral', higher: 'warning' };
const when = (iso) => new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso));
</script>

<template>
    <Head :title="t('measurements.optimizer.title')" />
    <div class="kit-page is-full">
        <PageHeader :title="t('measurements.title')" :description="t('measurements.description')" />
        <div class="flex flex-col gap-4">
            <MeasurementTabs active="optimizer" />
            <Alert tone="info" icon="ph:info" data-testid="optimizer-note">{{ t('measurements.optimizer.description') }} {{ t('measurements.no_benchmark') }}</Alert>

            <div class="grid grid-cols-2 gap-3 lg:grid-cols-6" data-testid="optimizer-stats">
                <StatCard :label="t('measurements.optimizer.summary.drafts')" :value="String(summary.drafts)" data-stat="drafts" />
                <StatCard :label="t('measurements.optimizer.summary.compared')" :value="String(summary.compared)" data-stat="compared" />
                <StatCard :label="t('measurements.optimizer.summary.not_comparable')" :value="String(summary.not_comparable)" data-stat="not_comparable" />
                <StatCard :label="t('measurements.optimizer.summary.lower')" :value="String(summary.lower)" data-stat="lower" />
                <StatCard :label="t('measurements.optimizer.summary.same')" :value="String(summary.same)" data-stat="same" />
                <StatCard :label="t('measurements.optimizer.summary.higher')" :value="String(summary.higher)" data-stat="higher" />
            </div>
            <div class="flex flex-col gap-1">
                <h2 class="type-h6 text-ink">{{ t('measurements.optimizer.summary.delta_pct') }}</h2>
                <DescribedFigures :figures="summary.delta_pct" unit="%" :empty-text="t('measurements.optimizer.empty_description')" />
            </div>

            <ListFilters :query="query" />
            <DataTable
                :columns="columns"
                :rows="list.rows"
                row-key="id"
                :row-href="(row) => row.href"
                :mobile-columns="['formula', 'before', 'after', 'delta']"
                v-model:sort="query.sort.value"
                :busy="query.busy.value"
                :title="t('measurements.optimizer.title')"
                :count="list.meta.total"
            >
                <template #cell-formula="{ row }">
                    <span class="flex flex-col"><bdi dir="ltr" class="font-semibold text-ink" :data-formula="row.formula_code">{{ row.formula_code }} · v{{ row.version }}</bdi><span class="text-label text-ink-3">{{ row.formula_name }}</span></span>
                </template>
                <template #cell-tier="{ row }">{{ row.tier ? t(`enums.product_tier.${row.tier}`) : '—' }}</template>
                <template #cell-before="{ row }">
                    <span class="flex flex-col" data-col="before"><Num :value="row.before_cost_per_kg" :decimals="2" reason-key="measurements.not_measured" /><span v-if="row.before_reason" class="text-label text-ink-3" data-testid="before-reason">{{ row.before_reason }}</span></span>
                </template>
                <template #cell-after="{ row }">
                    <span class="flex flex-col" data-col="after"><Num :value="row.after_cost_per_kg" :decimals="2" reason-key="measurements.not_measured" /><span v-if="row.after_reason" class="text-label text-ink-3">{{ row.after_reason }}</span></span>
                </template>
                <template #cell-delta="{ row }">
                    <span v-if="row.direction" class="flex items-center gap-2" data-col="delta" :data-direction="row.direction">
                        <Badge :tone="TONES[row.direction]" size="sm">{{ t(`measurements.optimizer.direction.${row.direction}`) }}</Badge>
                        <bdi dir="ltr" class="tnum">{{ row.delta_cost_per_kg }}</bdi>
                        <bdi dir="ltr" class="tnum text-ink-3">({{ row.delta_pct }}%)</bdi>
                    </span>
                    <span v-else class="text-ink-3" data-col="delta">—</span>
                </template>
                <template #cell-measured_at="{ row }"><bdi dir="ltr" class="tnum">{{ when(row.measured_at) }}</bdi></template>
                <template #cell-sources="{ row }">
                    <span class="flex flex-col text-label text-ink-3">
                        <span>{{ t('enums.measurement_source.cost_report') }}</span>
                        <bdi dir="ltr" class="font-mono">{{ row.before_hash ? row.before_hash.slice(0, 8) : '—' }} → {{ row.after_hash ? row.after_hash.slice(0, 8) : '—' }}</bdi>
                    </span>
                </template>
                <template #empty>
                    <EmptyState compact :icon="filtered ? 'ph:funnel-x' : 'ph:ruler'" :title="filtered ? t('filters.filtered_empty_title') : t('measurements.optimizer.empty_title')" :description="filtered ? t('filters.filtered_empty_description') : t('measurements.optimizer.empty_description')">
                        <template #actions>
                            <Button v-if="filtered" variant="secondary" icon="ph:funnel-x" @click="query.clear()">{{ t('filters.clear_all') }}</Button>
                        </template>
                    </EmptyState>
                </template>
            </DataTable>
            <Pagination v-model:page="query.page.value" v-model:per-page="query.per.value" :total="list.meta.total" :per-page-options="list.schema.perPageOptions" />
        </div>
    </div>
</template>
