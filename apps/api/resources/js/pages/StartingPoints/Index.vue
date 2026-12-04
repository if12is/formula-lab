<script setup>
/**
 * Sourced starting points (SP-1): what published sources say about each role of a product family, as ranges and, where a source
 * published one, a full formula. Every row shows its source, where in it, its own words, the retrieval date and an L1-L6 confidence;
 * a role no source covers says "no sourced range yet" and is never filled in. Everything here is a suggestion: "Use as starting point"
 * makes an ordinary DRAFT formula from your own materials, to edit, save and test in the lab.
 *
 * Ranges and formulas are filtered by family, role, source, confidence and basis (kept in the address); the coverage tab counts, per
 * family, how many template roles have a sourced range.
 */
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import { Alert, Badge, Button, Card, DataTable, EmptyState, PageHeader, Pagination, TabPanel, Tabs } from '@kit';
import ListFilters from '../../components/list/ListFilters.vue';
import RangeDrawer from '../../components/startingpoints/RangeDrawer.vue';
import RangeValue from '../../components/startingpoints/RangeValue.vue';
import SourceBadge from '../../components/startingpoints/SourceBadge.vue';
import UseStartingFormulaModal from '../../components/startingpoints/UseStartingFormulaModal.vue';
import { useI18n } from '../../composables/useI18n';
import { useListQuery } from '../../composables/useListQuery';

const props = defineProps({
    list: { type: Object, required: true },
    formulas: { type: Array, required: true },
    coverage: { type: Array, required: true },
    urls: { type: Object, required: true },
});

const { t } = useI18n();
const query = useListQuery(props.list.schema);
const tab = ref('ranges');
const drawerOpen = ref(false);
const selected = ref(null);
const useOpen = ref(false);
const usingFormula = ref(null);

const filtered = computed(() => query.activeCount.value > 0);
const tabs = computed(() => [
    { value: 'ranges', label: t('starting_points.tabs.ranges'), count: props.list.meta.total },
    { value: 'formulas', label: t('starting_points.tabs.formulas'), count: props.formulas.length },
    { value: 'coverage', label: t('starting_points.tabs.coverage'), count: props.coverage.length },
]);

const columns = computed(() => [
    { key: 'family', label: t('starting_points.columns.family'), hideBelow: 'md' },
    { key: 'role', label: t('starting_points.columns.role'), sortable: true },
    { key: 'material', label: t('starting_points.columns.material'), sortable: true, hideBelow: 'sm' },
    { key: 'range', label: t('starting_points.columns.range') },
    { key: 'context', label: t('starting_points.columns.context'), hideBelow: 'lg' },
    { key: 'confidence', label: t('starting_points.columns.source'), sortable: true },
]);
const coverageColumns = computed(() => [
    { key: 'name', label: t('starting_points.columns.family') },
    { key: 'sourced', label: t('starting_points.columns.sourced_roles') },
    { key: 'unsourced', label: t('starting_points.columns.unsourced_roles'), hideBelow: 'md' },
    { key: 'ranges', label: t('starting_points.columns.ranges'), hideBelow: 'md' },
    { key: 'formula', label: t('starting_points.columns.formula'), hideBelow: 'sm' },
]);
const formulaColumns = computed(() => [
    { key: 'role', label: t('starting_points.columns.role') },
    { key: 'material_class', label: t('starting_points.columns.material') },
    { key: 'percent', label: t('starting_points.columns.share') },
]);

function openRange(row) {
    selected.value = row;
    drawerOpen.value = true;
}

function startFrom(formula) {
    usingFormula.value = formula;
    useOpen.value = true;
}
</script>

<template>
    <Head :title="t('starting_points.title')" />
    <div class="kit-page is-full">
        <PageHeader :title="t('starting_points.title')" :description="t('starting_points.description')">
            <template #actions>
                <Button variant="secondary" icon="ph:chart-bar" :href="urls.usageRanges" data-testid="open-usage-ranges">{{ t('usage_ranges.open') }}</Button>
            </template>
        </PageHeader>

        <Alert tone="warning" icon="ph:flask" class="mb-4" data-testid="suggestion-alert" :title="t('starting_points.suggestion_title')">{{ t('starting_points.suggestion_notice') }}</Alert>

        <div class="flex flex-col gap-4">
            <ListFilters :query="query" />

            <Tabs v-model="tab" :items="tabs" :aria-label="t('starting_points.title')">
                <TabPanel value="ranges">
                    <DataTable
                        :columns="columns"
                        :rows="list.rows"
                        row-key="id"
                        :mobile-columns="['role', 'range']"
                        v-model:sort="query.sort.value"
                        :busy="query.busy.value"
                        :title="t('starting_points.tabs.ranges')"
                        :count="list.meta.total"
                        data-testid="ranges-table"
                        @row-click="openRange"
                    >
                        <template #cell-family="{ row }">{{ row.family }}</template>
                        <template #cell-role="{ row }">
                            <button type="button" class="text-start font-semibold text-primary-ink underline-offset-2 hover:underline" data-testid="open-range" @click.stop="openRange(row)">{{ t(`families.roles.${row.role}`) }}</button>
                        </template>
                        <template #cell-material="{ row }"><span v-if="row.material_class" dir="auto">{{ row.material_class }}</span><span v-else class="text-ink-3">—</span></template>
                        <template #cell-range="{ row }"><RangeValue :min="row.min" :typical="row.typical" :max="row.max" :basis="row.basis" /></template>
                        <template #cell-context="{ row }">{{ t(`starting_points.contexts.${row.context}`) }}</template>
                        <template #cell-confidence="{ row }"><SourceBadge :source="row.source" :confidence="row.confidence" compact /></template>
                        <template #empty>
                            <EmptyState
                                compact
                                :icon="filtered ? 'ph:funnel-x' : 'ph:ruler'"
                                :title="filtered ? t('filters.filtered_empty_title') : t('starting_points.empty_title')"
                                :description="filtered ? t('filters.filtered_empty_description') : t('starting_points.empty_description')"
                            />
                        </template>
                    </DataTable>
                    <Pagination class="mt-4" v-model:page="query.page.value" v-model:per-page="query.per.value" :total="list.meta.total" :per-page-options="list.schema.perPageOptions" />
                </TabPanel>

                <TabPanel value="formulas">
                    <EmptyState v-if="formulas.length === 0" variant="dashed" icon="ph:flask" :title="t('starting_points.formulas_empty_title')" :description="t('starting_points.formulas_empty_description')" data-testid="formulas-empty" />
                    <div v-else class="flex flex-col gap-4">
                        <Card v-for="formula in formulas" :key="formula.code" :title="formula.name" :description="formula.family" :data-testid="`starting-formula-${formula.code}`">
                            <template #actions>
                                <Badge tone="warning" dot>{{ t(`starting_points.status.${formula.status}`) }}</Badge>
                                <Badge tone="neutral" mono>{{ t(`starting_points.basis_short.${formula.basis}`) }}</Badge>
                                <Button size="sm" icon="ph:flask" :disabled="!formula.importable" :data-testid="`use-starting-${formula.code}`" @click="startFrom(formula)">{{ t('starting_points.use.open') }}</Button>
                            </template>
                            <div class="flex flex-col gap-3">
                                <SourceBadge :source="formula.source" :confidence="formula.confidence" />
                                <Alert v-if="!formula.importable" tone="info" icon="ph:info" :data-testid="`not-importable-${formula.code}`">{{ t(`starting_points.not_importable.${formula.not_importable_reason}`) }}</Alert>
                                <DataTable :columns="formulaColumns" :rows="formula.lines" row-key="role" :title="formula.name">
                                    <template #cell-role="{ row }">{{ t(`families.roles.${row.role}`) }}</template>
                                    <template #cell-material_class="{ row }"><span v-if="row.material_class" dir="auto">{{ row.material_class }}</span><span v-else class="text-ink-3">—</span></template>
                                    <template #cell-percent="{ row }">
                                        <span v-if="row.qs" class="text-ink-2">{{ t('starting_points.share_qs') }}</span>
                                        <span v-else><bdi dir="ltr" class="tnum font-semibold">{{ row.percent }}</bdi> <bdi dir="ltr" class="text-ink-2">{{ t(`starting_points.basis_short.${formula.basis}`) }}</bdi></span>
                                    </template>
                                </DataTable>
                                <ul v-if="formula.extra_lines.length" class="text-label text-ink-2">
                                    <li v-for="extra in formula.extra_lines" :key="extra.name" dir="auto">
                                        {{ t('starting_points.extra_line', { name: extra.name }) }} <bdi dir="ltr" class="tnum font-semibold">{{ extra.percent }} {{ t(`starting_points.basis_short.${extra.basis}`) }}</bdi> — {{ extra.note }}
                                    </li>
                                </ul>
                                <blockquote dir="auto" class="border-s-2 border-line ps-3 text-label text-ink-2">{{ formula.quote }}</blockquote>
                                <p class="text-label text-ink-3" dir="auto">{{ formula.locator }}</p>
                                <p v-if="formula.note" class="text-label text-ink-3" dir="auto">{{ formula.note }}</p>
                            </div>
                        </Card>
                    </div>
                </TabPanel>

                <TabPanel value="coverage">
                    <p class="mb-3 max-w-prose text-label text-ink-3">{{ t('starting_points.coverage_intro') }}</p>
                    <DataTable :columns="coverageColumns" :rows="coverage" row-key="code" :mobile-columns="['name', 'sourced']" :title="t('starting_points.tabs.coverage')" data-testid="coverage-table">
                        <template #cell-name="{ row }"><span class="font-semibold text-ink">{{ row.name }}</span></template>
                        <template #cell-sourced="{ row }"><bdi dir="ltr" class="tnum">{{ row.sourced }} / {{ row.roles }}</bdi></template>
                        <template #cell-unsourced="{ row }">
                            <span v-if="row.unsourced_roles.length === 0" class="text-ink-3">—</span>
                            <span v-else class="flex flex-wrap gap-1"><Badge v-for="role in row.unsourced_roles" :key="role" tone="neutral">{{ t(`families.roles.${role}`) }}</Badge></span>
                        </template>
                        <template #cell-ranges="{ row }"><bdi dir="ltr" class="tnum">{{ row.ranges }}</bdi></template>
                        <template #cell-formula="{ row }"><Badge :tone="row.has_formula ? 'info' : 'neutral'">{{ row.has_formula ? t('starting_points.formula_yes') : t('starting_points.no_sourced_formula') }}</Badge></template>
                    </DataTable>
                </TabPanel>
            </Tabs>
        </div>

        <RangeDrawer v-model:open="drawerOpen" :range="selected" />
        <UseStartingFormulaModal v-model:open="useOpen" :formula="usingFormula" :urls="urls" />
    </div>
</template>
