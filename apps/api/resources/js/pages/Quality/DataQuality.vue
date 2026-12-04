<script setup>
/**
 * X-01: the share of each confidence level (L1 to L7) among the values real calculations actually used, per product family and per calculation, from the
 * newest snapshot. Every figure is the engine's, shown as given; with nothing used there is no share (never a 0 %). A family, a calculation or a level
 * opens the values behind it in the list below (search, filters and sort live in the URL), each with the link that fixes it.
 */
import { computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Alert, Button, Card, DataTable, EmptyState, PageHeader, Pagination, StatCard } from '@kit';
import ListFilters from '../../components/list/ListFilters.vue';
import ConfidenceShares from '../../components/quality/ConfidenceShares.vue';
import ConfidenceState from '../../components/quality/ConfidenceState.vue';
import { useI18n } from '../../composables/useI18n';
import { useListQuery } from '../../composables/useListQuery';

const props = defineProps({
    snapshot: { type: Object, default: null },
    summary: { type: Object, default: null },
    list: { type: Object, default: null },
    unrecordedVersions: { type: Number, default: null },
    coverage: { type: Object, default: null },
    urls: { type: Object, required: true },
});

const { t } = useI18n();
// The list's schema exists only once a snapshot does; the composable still needs one.
const EMPTY_SCHEMA = { filters: [], sorts: [], defaults: { sort: 'confidence', dir: 'desc', per: 25 }, perPageOptions: [25] };
const query = useListQuery(props.list?.schema ?? EMPTY_SCHEMA);

const taking = computed(() => query.busy.value);
const takeSnapshot = () => router.post(props.urls.snapshot, {}, { preserveScroll: true });

/** Opens the values behind a figure: sets one filter of the list below (the page goes back to 1). */
const open = (key, value) => { query.filterValues.value = { ...query.filterValues.value, [key]: value }; };

const overall = computed(() => props.summary?.overall ?? null);
const share = (value) => (value === null || value === undefined ? null : `${value}%`);
const filtered = computed(() => query.activeCount.value > 0);

const groupColumns = computed(() => [
    { key: 'label', label: t('data_quality.tables.family') },
    { key: 'used', label: t('data_quality.tables.used') },
    { key: 'l1l2', label: t('data_quality.tables.l1l2') },
    { key: 'unknown', label: t('data_quality.tables.unknown'), hideBelow: 'md' },
    { key: 'missing', label: t('data_quality.tables.missing'), hideBelow: 'md' },
    { key: 'open', label: '' },
]);
const calcColumns = computed(() => groupColumns.value.map((column) => (column.key === 'label' ? { ...column, label: t('data_quality.tables.calc') } : column)));

const listColumns = computed(() => [
    { key: 'subject', label: t('data_quality.list.columns.subject'), sortable: true },
    { key: 'entity', label: t('data_quality.list.columns.entity'), sortable: true },
    { key: 'calc', label: t('data_quality.list.columns.calc'), sortable: true, hideBelow: 'lg' },
    { key: 'kind', label: t('data_quality.list.columns.kind'), sortable: true, hideBelow: 'lg' },
    { key: 'source', label: t('data_quality.list.columns.source'), hideBelow: 'md' },
    { key: 'confidence', label: t('data_quality.list.columns.confidence'), sortable: true },
    { key: 'fix', label: t('data_quality.list.columns.fix') },
]);

const takenAt = computed(() => (props.snapshot ? new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(props.snapshot.taken_at)) : ''));
</script>

<template>
    <Head :title="t('data_quality.title')" />
    <div class="kit-page is-full">
        <PageHeader :title="t('data_quality.title')" :description="t('data_quality.description')">
            <template #actions>
                <Button :variant="snapshot ? 'secondary' : 'primary'" icon="ph:camera" :loading="taking" data-testid="take-snapshot" @click="takeSnapshot">
                    {{ snapshot ? t('data_quality.retake_snapshot') : t('data_quality.take_snapshot') }}
                </Button>
            </template>
        </PageHeader>

        <Card v-if="coverage" :title="t('data_quality.coverage.title')" class="mb-4" data-testid="delivered-coverage">
            <p class="mb-3 text-label text-ink-3">{{ t('data_quality.coverage.description') }}</p>
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <StatCard :label="t('data_quality.coverage.percent')" :value="share(coverage.percent)" :reason="t('data_quality.coverage.nothing_used')" data-stat="coverage-percent" />
                <StatCard :label="t('data_quality.coverage.used')" :value="coverage.used" data-stat="coverage-used" />
                <StatCard :label="t('data_quality.coverage.covered')" :value="coverage.covered" data-stat="coverage-covered" />
                <StatCard :label="t('data_quality.coverage.formulas')" :value="String(coverage.formulas_count)" data-stat="coverage-formulas" />
            </div>
            <p class="mt-3 text-label text-ink-2" data-testid="coverage-basis">{{ t('data_quality.coverage.current_basis', { basis: coverage.default_basis_label }) }}</p>
            <Alert tone="info" icon="ph:info" class="mt-3" data-testid="coverage-note">{{ t('data_quality.coverage.note') }}</Alert>
            <div v-if="coverage.uncovered.length" class="mt-3" data-testid="coverage-uncovered">
                <p class="text-label font-semibold text-ink">{{ t('data_quality.coverage.uncovered_title') }}</p>
                <ul class="mt-1 flex flex-wrap gap-x-4 gap-y-1">
                    <li v-for="material in coverage.uncovered" :key="material.id"><Link :href="material.href" class="text-primary underline-offset-2 hover:underline">{{ material.name }}</Link></li>
                </ul>
                <p v-if="coverage.uncovered_count > coverage.uncovered.length" class="mt-1 text-label text-ink-3">{{ t('data_quality.coverage.more', { count: coverage.uncovered_count - coverage.uncovered.length }) }}</p>
            </div>
        </Card>

        <EmptyState v-if="!snapshot" icon="ph:chart-pie-slice" :title="t('data_quality.no_snapshot_title')" :description="t('data_quality.no_snapshot_description')" data-testid="no-snapshot">
            <template #actions>
                <Button icon="ph:camera" @click="takeSnapshot">{{ t('data_quality.take_snapshot') }}</Button>
            </template>
        </EmptyState>

        <div v-else class="flex flex-col gap-4">
            <Alert tone="info" icon="ph:info" data-testid="dq-method">{{ t('data_quality.method') }}</Alert>
            <p class="flex flex-wrap items-center gap-x-4 gap-y-1 text-label text-ink-3" data-testid="snapshot-meta">
                <span>{{ t('data_quality.snapshot.taken_at') }}: <bdi dir="ltr" class="tnum text-ink-2">{{ takenAt }}</bdi></span>
                <span>{{ t('data_quality.snapshot.taken_by') }}: <span class="text-ink-2">{{ snapshot.taken_by ?? t('data_quality.snapshot.no_user') }}</span></span>
                <span>{{ t('data_quality.snapshot.uses') }}: <bdi dir="ltr" class="tnum text-ink-2">{{ snapshot.uses_count }}</bdi></span>
                <span>{{ t('data_quality.snapshot.formulas') }}: <bdi dir="ltr" class="tnum text-ink-2">{{ snapshot.formulas_count }}</bdi></span>
                <span>{{ t('data_quality.snapshot.hash') }}: <bdi dir="ltr" class="font-mono text-ink-2">{{ snapshot.input_hash.slice(0, 12) }}</bdi></span>
            </p>
            <Alert v-if="unrecordedVersions" tone="warning" icon="ph:warning" data-testid="unrecorded-versions">{{ t('data_quality.unrecorded_versions', { count: unrecordedVersions }) }}</Alert>

            <div class="grid grid-cols-2 gap-3 lg:grid-cols-5" data-testid="dq-stats">
                <StatCard :label="t('data_quality.overall.l1l2')" :value="share(overall.l1l2SharePct)" :reason="t('data_quality.overall.nothing_used')" :caption="t('data_quality.overall.l1l2_hint')" data-stat="l1l2" />
                <StatCard :label="t('data_quality.overall.below_l2')" :value="share(overall.belowL2SharePct)" :reason="t('data_quality.overall.nothing_used')" :caption="t('data_quality.overall.below_l2_hint')" data-stat="below_l2" />
                <StatCard :label="t('data_quality.overall.used')" :value="overall.used" data-stat="used" />
                <StatCard :label="t('data_quality.overall.unknown')" :value="overall.unknown" :caption="share(overall.unknownSharePct)" data-stat="unknown" />
                <StatCard :label="t('data_quality.overall.missing')" :value="overall.missing" data-stat="missing" />
            </div>

            <Card :title="t('data_quality.overall.title')" data-testid="overall-card">
                <p v-if="overall.used === '0'" class="text-label text-ink-3" data-testid="nothing-used">{{ t('data_quality.overall.nothing_used') }}</p>
                <ConfidenceShares v-else :shares="overall" @pick="(level) => open('level', level)" />
            </Card>

            <div class="grid gap-4 lg:grid-cols-2">
                <Card :title="t('data_quality.tables.by_family')" padding="none">
                    <DataTable :columns="groupColumns" :rows="summary.by_family" row-key="key" flush :mobile-columns="['label', 'used', 'l1l2']" data-testid="by-family">
                        <template #cell-label="{ row }"><span class="text-ink" :data-family="row.key">{{ row.label }}</span></template>
                        <template #cell-used="{ row }"><bdi dir="ltr" class="tnum">{{ row.used }}</bdi></template>
                        <template #cell-l1l2="{ row }"><bdi dir="ltr" class="tnum font-semibold" :data-l1l2="row.key">{{ share(row.l1l2SharePct) ?? t('data_quality.tables.no_share') }}</bdi></template>
                        <template #cell-unknown="{ row }"><bdi dir="ltr" class="tnum">{{ row.unknown }}</bdi></template>
                        <template #cell-missing="{ row }"><bdi dir="ltr" class="tnum">{{ row.missing }}</bdi></template>
                        <template #cell-open="{ row }"><Button size="sm" variant="secondary" @click="open('family', row.key)">{{ t('data_quality.tables.open') }}</Button></template>
                        <template #empty><p class="p-4 text-label text-ink-3">{{ t('data_quality.tables.empty') }}</p></template>
                    </DataTable>
                </Card>
                <Card :title="t('data_quality.tables.by_calc')" padding="none">
                    <DataTable :columns="calcColumns" :rows="summary.by_calc" row-key="key" flush :mobile-columns="['label', 'used', 'l1l2']" data-testid="by-calc">
                        <template #cell-label="{ row }"><span class="text-ink" :data-calc="row.key">{{ row.label }}</span></template>
                        <template #cell-used="{ row }"><bdi dir="ltr" class="tnum">{{ row.used }}</bdi></template>
                        <template #cell-l1l2="{ row }"><bdi dir="ltr" class="tnum font-semibold" :data-l1l2="row.key">{{ share(row.l1l2SharePct) ?? t('data_quality.tables.no_share') }}</bdi></template>
                        <template #cell-unknown="{ row }"><bdi dir="ltr" class="tnum">{{ row.unknown }}</bdi></template>
                        <template #cell-missing="{ row }"><bdi dir="ltr" class="tnum">{{ row.missing }}</bdi></template>
                        <template #cell-open="{ row }"><Button size="sm" variant="secondary" @click="open('calc', row.key)">{{ t('data_quality.tables.open') }}</Button></template>
                        <template #empty><p class="p-4 text-label text-ink-3">{{ t('data_quality.tables.empty') }}</p></template>
                    </DataTable>
                </Card>
            </div>

            <div class="flex flex-col gap-3" data-testid="values-list">
                <div>
                    <h2 class="type-h5 text-ink">{{ t('data_quality.list.title') }}</h2>
                    <p class="text-label text-ink-3">{{ t('data_quality.list.description') }}</p>
                </div>
                <ListFilters :query="query" />
                <DataTable
                    :columns="listColumns"
                    :rows="list.rows"
                    row-key="id"
                    :mobile-columns="['entity', 'confidence', 'fix']"
                    v-model:sort="query.sort.value"
                    :busy="query.busy.value"
                    :title="t('data_quality.list.title')"
                    :count="list.meta.total"
                >
                    <template #cell-subject="{ row }"><bdi dir="ltr" class="text-ink" :data-subject="row.subject">{{ row.subject }}</bdi></template>
                    <template #cell-entity="{ row }">
                        <span class="flex flex-col"><span class="text-ink">{{ row.entity }}</span><span v-if="row.reason" class="text-label text-ink-3" data-testid="use-reason">{{ row.reason }}</span></span>
                    </template>
                    <template #cell-calc="{ row }">{{ t(`enums.data_quality_calc.${row.calc}`) }}</template>
                    <template #cell-kind="{ row }">{{ t(`enums.usage_value_kind.${row.kind}`) }}</template>
                    <template #cell-source="{ row }"><span class="text-ink-2">{{ row.source ?? '—' }}</span></template>
                    <template #cell-confidence="{ row }"><span :data-use-status="row.status"><ConfidenceState :confidence="row.confidence" :status="row.status" /></span></template>
                    <template #cell-fix="{ row }"><Button v-if="row.fix_url" size="sm" variant="secondary" icon="ph:wrench" :href="row.fix_url" data-testid="fix-link">{{ t('data_quality.list.fix') }}</Button></template>
                    <template #empty>
                        <EmptyState compact :icon="filtered ? 'ph:funnel-x' : 'ph:tray'" :title="filtered ? t('filters.filtered_empty_title') : t('data_quality.list.empty_title')" :description="filtered ? t('filters.filtered_empty_description') : t('data_quality.list.empty_description')">
                            <template #actions>
                                <Button v-if="filtered" variant="secondary" icon="ph:funnel-x" @click="query.clear()">{{ t('filters.clear_all') }}</Button>
                            </template>
                        </EmptyState>
                    </template>
                </DataTable>
                <Pagination v-model:page="query.page.value" v-model:per-page="query.per.value" :total="list.meta.total" :per-page-options="list.schema.perPageOptions" />
            </div>
        </div>
    </div>
</template>
