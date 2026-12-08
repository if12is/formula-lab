<script setup>
/**
 * Reference data (E-01, E-02, E-05, E-07, E-11, E-12, E-13, V-03): a read-only browser of what the import commands read from the publishers: the CosIng
 * annexes (II to VI), the IFRA standards with their limit per product category (51st Amendment), the IFRA categories with the product types placed in
 * them, the Codex oil ranges and the DID list (both typed in from the source with a review flag), the UK frame formulations (E-03), the Open Beauty Facts products sold in Egypt (E-09, market analysis only), the quality report of every import, the run history of
 * the scheduled imports, the watch over the announcement pages (X-02, X-03) and the licence register.
 * Each data tab says where its rows came from (document version, the day it was read, the file's SHA-256, its confidence) and carries the licence
 * and attribution note. Nothing is typed in here: imports run from the command line, and a value the source does not state is a dash.
 *
 * Every tab filters by search (name, CAS, INCI), annex or category, status and more; the state is kept in the address.
 */
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { Alert, Badge, Card, DataTable, EmptyState, PageHeader, Pagination, TabPanel, Tabs } from '@kit';
import ListFilters from '../../components/list/ListFilters.vue';
import CodexTable from '../../components/referencedata/CodexTable.vue';
import CosingEntryDrawer from '../../components/referencedata/CosingEntryDrawer.vue';
import DidTable from '../../components/referencedata/DidTable.vue';
import FrameCoverage from '../../components/referencedata/FrameCoverage.vue';
import FrameConstraints from '../../components/referencedata/FrameConstraints.vue';
import FrameTable from '../../components/referencedata/FrameTable.vue';
import ObfTable from '../../components/referencedata/ObfTable.vue';
import PubchemTable from '../../components/referencedata/PubchemTable.vue';
import SoapCodexReport from '../../components/referencedata/SoapCodexReport.vue';
import SoapTable from '../../components/referencedata/SoapTable.vue';
import EtlRunsTable from '../../components/referencedata/EtlRunsTable.vue';
import ReferenceWatchTable from '../../components/referencedata/ReferenceWatchTable.vue';
import ImportQualityTable from '../../components/referencedata/ImportQualityTable.vue';
import LicenceRegisterTable from '../../components/referencedata/LicenceRegisterTable.vue';
import IfraLimitValue from '../../components/referencedata/IfraLimitValue.vue';
import IfraStandardDrawer from '../../components/referencedata/IfraStandardDrawer.vue';
import ReferenceSourcePanel from '../../components/referencedata/ReferenceSourcePanel.vue';
import { useI18n } from '../../composables/useI18n';
import { useListQuery } from '../../composables/useListQuery';

const props = defineProps({
    view: { type: String, required: true },
    tabs: { type: Array, required: true },
    list: { type: Object, required: true },
    categories: { type: Array, required: true },
    tableCategories: { type: Array, required: true },
    coverage: { type: Object, default: null },
    constraints: { type: Array, default: null },
    comparison: { type: Object, default: null },
    sources: { type: Array, required: true },
    licence: { type: Object, default: null },
    schedule: { type: Array, default: () => [] },
    watch: { type: Object, default: null },
    importCommand: { type: String, required: true },
});

const { t } = useI18n();
const query = useListQuery(props.list.schema);
const drawerOpen = ref(false);
const selected = ref(null);

const filtered = computed(() => query.activeCount.value > 0);
const tabItems = computed(() => props.tabs.map((tab) => ({ value: tab.value, label: tab.label, count: tab.count })));

const cosingColumns = computed(() => [
    { key: 'annex', label: t('reference_data.cosing.columns.annex'), sortable: true },
    { key: 'ref', label: t('reference_data.cosing.columns.ref'), sortable: true },
    { key: 'name', label: t('reference_data.cosing.columns.name'), sortable: true },
    { key: 'inci', label: t('reference_data.cosing.columns.inci'), hideBelow: 'lg' },
    { key: 'cas', label: t('reference_data.cosing.columns.cas'), hideBelow: 'md' },
    { key: 'product_type', label: t('reference_data.cosing.columns.product_type'), hideBelow: 'xl' },
    { key: 'max', label: t('reference_data.cosing.columns.max'), hideBelow: 'sm' },
    { key: 'updated', label: t('reference_data.cosing.columns.updated'), sortable: true, hideBelow: 'lg' },
]);
const ifraColumns = computed(() => [
    { key: 'key', label: t('reference_data.ifra.columns.key'), sortable: true, hideBelow: 'md' },
    { key: 'name', label: t('reference_data.ifra.columns.name'), sortable: true },
    { key: 'cas', label: t('reference_data.ifra.columns.cas'), hideBelow: 'lg' },
    { key: 'type', label: t('reference_data.ifra.columns.type'), hideBelow: 'xl' },
    { key: 'amendment', label: t('reference_data.ifra.columns.amendment'), sortable: true, hideBelow: 'md' },
    ...props.tableCategories.map((code) => ({ key: `cat_${code}`, label: t('reference_data.ifra.category', { code }), hideBelow: 'sm' })),
]);
const productColumns = computed(() => [
    { key: 'category', label: t('reference_data.categories.columns.category'), sortable: true },
    { key: 'product', label: t('reference_data.categories.columns.product'), sortable: true },
    { key: 'wording', label: t('reference_data.categories.columns.wording'), hideBelow: 'md' },
]);
const categoryColumns = computed(() => [
    { key: 'code', label: t('reference_data.categories.columns.category') },
    { key: 'description', label: t('reference_data.categories.columns.wording') },
    { key: 'product_types', label: t('reference_data.categories.columns.product_types'), hideBelow: 'sm' },
    { key: 'limits', label: t('reference_data.categories.columns.limits'), hideBelow: 'sm' },
]);

const limitOf = (row, code) => row.limits.find((limit) => limit.category === code);

function goTo(value) {
    const tab = props.tabs.find((candidate) => candidate.value === value);
    if (tab && value !== props.view) {
        router.get(tab.href);
    }
}

function open(row) {
    selected.value = row;
    drawerOpen.value = true;
}
</script>

<template>
    <Head :title="t('reference_data.title')" />
    <div class="kit-page is-full">
        <PageHeader :title="t('reference_data.title')" :description="t('reference_data.description')" />

        <Alert tone="info" icon="ph:books" class="mb-4" data-testid="reference-notice" :title="t(`reference_data.${view}.notice_title`)">{{ t(`reference_data.${view}.notice`) }}</Alert>

        <div class="flex flex-col gap-4">
            <Tabs :model-value="view" :items="tabItems" :aria-label="t('reference_data.title')" @update:model-value="goTo">
                <TabPanel :value="view">
                    <div class="flex flex-col gap-4">
                        <ReferenceSourcePanel v-if="licence" :sources="sources" :licence="licence" :import-command="importCommand" />

                        <Card v-if="view === 'categories' && categories.length" :title="t('reference_data.categories.summary_title')" :description="t('reference_data.categories.summary_description')">
                            <DataTable :columns="categoryColumns" :rows="categories" row-key="code" :mobile-columns="['code', 'description']" :title="t('reference_data.categories.summary_title')" data-testid="categories-table">
                                <template #cell-code="{ row }"><Badge tone="info" mono>{{ t('reference_data.ifra.category', { code: row.code }) }}</Badge></template>
                                <template #cell-description="{ row }"><span dir="auto">{{ row.description ?? '—' }}</span></template>
                                <template #cell-product_types="{ row }"><bdi dir="ltr" class="tnum">{{ row.product_types }}</bdi></template>
                                <template #cell-limits="{ row }"><bdi dir="ltr" class="tnum">{{ row.limits }}</bdi></template>
                            </DataTable>
                        </Card>

                        <FrameCoverage v-if="view === 'frame' && coverage" :coverage="coverage" />
                        <FrameConstraints v-if="view === 'frame' && constraints" :constraints="constraints" />
                        <SoapCodexReport v-if="view === 'soap' && comparison" :comparison="comparison" />

                        <ListFilters :query="query" />

                        <template v-if="view === 'cosing'">
                            <DataTable
                                :columns="cosingColumns"
                                :rows="list.rows"
                                row-key="id"
                                :mobile-columns="['name', 'max']"
                                v-model:sort="query.sort.value"
                                :busy="query.busy.value"
                                :title="t('reference_data.cosing.title')"
                                :count="list.meta.total"
                                data-testid="cosing-table"
                                @row-click="open"
                            >
                                <template #cell-annex="{ row }"><Badge tone="neutral" mono>{{ row.annex }}</Badge></template>
                                <template #cell-ref="{ row }"><bdi dir="ltr" class="tnum">{{ row.ref }}</bdi></template>
                                <template #cell-name="{ row }">
                                    <button type="button" class="text-start font-semibold text-primary-ink underline-offset-2 hover:underline" dir="auto" data-testid="open-row" @click.stop="open(row)">{{ row.name }}</button>
                                    <Badge v-if="row.removed" tone="warning" class="ms-2">{{ t('reference_data.status.removed') }}</Badge>
                                </template>
                                <template #cell-inci="{ row }"><span dir="auto">{{ row.inci ?? '—' }}</span></template>
                                <template #cell-cas="{ row }">
                                    <span v-if="row.cas.length === 0" class="text-ink-3">—</span>
                                    <bdi v-else dir="ltr" class="tnum">{{ row.cas.join(' · ') }}</bdi>
                                </template>
                                <template #cell-product_type="{ row }"><span class="line-clamp-2" dir="auto">{{ row.product_type ?? '—' }}</span></template>
                                <template #cell-max="{ row }">
                                    <span v-if="row.max_percent !== null" class="whitespace-nowrap"><bdi dir="ltr" class="tnum font-semibold">{{ row.max_percent }}</bdi> <span class="text-ink-3">%</span></span>
                                    <span v-else-if="row.max_raw" class="line-clamp-2 text-label text-ink-2" dir="auto" :title="row.max_raw">{{ row.max_raw }}</span>
                                    <span v-else class="text-ink-3">—</span>
                                </template>
                                <template #cell-updated="{ row }"><bdi dir="ltr" class="tnum">{{ row.updated_on ?? '—' }}</bdi></template>
                                <template #empty>
                                    <EmptyState compact :icon="filtered ? 'ph:funnel-x' : 'ph:books'" :title="filtered ? t('filters.filtered_empty_title') : t('reference_data.empty_title')" :description="filtered ? t('filters.filtered_empty_description') : t('reference_data.empty_description', { command: importCommand })" />
                                </template>
                            </DataTable>
                        </template>

                        <template v-else-if="view === 'ifra'">
                            <DataTable
                                :columns="ifraColumns"
                                :rows="list.rows"
                                row-key="id"
                                :mobile-columns="['name', 'cat_4']"
                                v-model:sort="query.sort.value"
                                :busy="query.busy.value"
                                :title="t('reference_data.ifra.title')"
                                :count="list.meta.total"
                                data-testid="ifra-table"
                                @row-click="open"
                            >
                                <template #cell-key="{ row }"><bdi dir="ltr" class="font-mono text-label">{{ row.key }}</bdi></template>
                                <template #cell-name="{ row }">
                                    <button type="button" class="text-start font-semibold text-primary-ink underline-offset-2 hover:underline" dir="auto" data-testid="open-row" @click.stop="open(row)">{{ row.name }}</button>
                                    <Badge v-if="row.removed" tone="warning" class="ms-2">{{ t('reference_data.status.removed') }}</Badge>
                                </template>
                                <template #cell-cas="{ row }">
                                    <span v-if="row.cas.length === 0" class="text-ink-3">—</span>
                                    <bdi v-else dir="ltr" class="tnum text-label">{{ row.cas.slice(0, 2).join(' · ') }}<template v-if="row.cas.length > 2"> +{{ row.cas.length - 2 }}</template></bdi>
                                </template>
                                <template #cell-type="{ row }"><span class="flex flex-wrap gap-1"><Badge v-for="type in row.types" :key="type" tone="neutral">{{ t(`reference_data.ifra.types.${type}`) }}</Badge></span></template>
                                <template #cell-amendment="{ row }"><bdi dir="ltr" class="tnum">{{ row.amendment ?? '—' }}</bdi></template>
                                <template v-for="code in tableCategories" :key="code" #[`cell-cat_${code}`]="{ row }">
                                    <IfraLimitValue v-if="limitOf(row, code)" :kind="limitOf(row, code).kind" :limit="limitOf(row, code).limit" :raw-text="limitOf(row, code).raw_text" />
                                    <span v-else class="text-ink-3">—</span>
                                </template>
                                <template #empty>
                                    <EmptyState compact :icon="filtered ? 'ph:funnel-x' : 'ph:books'" :title="filtered ? t('filters.filtered_empty_title') : t('reference_data.empty_title')" :description="filtered ? t('filters.filtered_empty_description') : t('reference_data.empty_description', { command: importCommand })" />
                                </template>
                            </DataTable>
                        </template>

                        <CodexTable v-else-if="view === 'codex'" :list="list" :query="query" :import-command="importCommand" />
                        <DidTable v-else-if="view === 'did'" :list="list" :query="query" :import-command="importCommand" />
                        <FrameTable v-else-if="view === 'frame'" :list="list" :query="query" :import-command="importCommand" />
                        <ObfTable v-else-if="view === 'obf'" :list="list" :query="query" :import-command="importCommand" />
                        <PubchemTable v-else-if="view === 'pubchem'" :list="list" :query="query" :import-command="importCommand" />
                        <SoapTable v-else-if="view === 'soap'" :list="list" :query="query" :import-command="importCommand" />
                        <ImportQualityTable v-else-if="view === 'quality'" :list="list" :query="query" :import-command="importCommand" />
                        <EtlRunsTable v-else-if="view === 'runs'" :list="list" :query="query" :schedule="schedule" :import-command="importCommand" />
                        <ReferenceWatchTable v-else-if="view === 'watch' && watch" :list="list" :query="query" :watch="watch" :import-command="importCommand" />
                        <LicenceRegisterTable v-else-if="view === 'licences'" :list="list" :query="query" :import-command="importCommand" />

                        <template v-else>
                            <DataTable
                                :columns="productColumns"
                                :rows="list.rows"
                                row-key="id"
                                :mobile-columns="['category', 'product']"
                                v-model:sort="query.sort.value"
                                :busy="query.busy.value"
                                :title="t('reference_data.categories.title')"
                                :count="list.meta.total"
                                data-testid="product-types-table"
                            >
                                <template #cell-category="{ row }"><Badge tone="info" mono>{{ t('reference_data.ifra.category', { code: row.category }) }}</Badge></template>
                                <template #cell-product="{ row }">
                                    <span dir="auto">{{ row.product_type }}</span>
                                    <Badge v-if="row.removed" tone="warning" class="ms-2">{{ t('reference_data.status.removed') }}</Badge>
                                </template>
                                <template #cell-wording="{ row }"><span class="text-ink-2" dir="auto">{{ row.wording ?? '—' }}</span></template>
                                <template #empty>
                                    <EmptyState compact :icon="filtered ? 'ph:funnel-x' : 'ph:books'" :title="filtered ? t('filters.filtered_empty_title') : t('reference_data.empty_title')" :description="filtered ? t('filters.filtered_empty_description') : t('reference_data.empty_description', { command: importCommand })" />
                                </template>
                            </DataTable>
                        </template>

                        <Pagination v-model:page="query.page.value" v-model:per-page="query.per.value" :total="list.meta.total" :per-page-options="list.schema.perPageOptions" />
                    </div>
                </TabPanel>
            </Tabs>
        </div>

        <CosingEntryDrawer v-if="view === 'cosing'" v-model:open="drawerOpen" :entry="selected" />
        <IfraStandardDrawer v-else-if="view === 'ifra'" v-model:open="drawerOpen" :standard="selected" />
    </div>
</template>
