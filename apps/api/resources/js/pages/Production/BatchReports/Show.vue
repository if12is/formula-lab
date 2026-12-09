<script setup>
/**
 * F-12: the signed batch report of a closed batch, as the engine built it. Every figure is the document's own display string (the engine
 * rounded it once); the page adds nothing and works nothing out. The hash printed on the paper is the report hash: the formula (version
 * hash and lines), the data version and the engine version are inside it. "Verification" is the server re-computing the report from the stored
 * inputs with the same engine, shown beside the recorded hash; a hash read off a printed copy can be looked up here too.
 */
import { Head, useForm } from '@inertiajs/vue3';
import { Alert, Badge, Button, Card, DataTable, DescriptionList, FormField, Input } from '@kit';
import { computed } from 'vue';
import PreviewShell from '../../../components/print/PreviewShell.vue';
import EngineMissing from '../../../components/explain/EngineMissing.vue';
import { useDateTime } from '../../../composables/useDateTime';
import { useI18n } from '../../../composables/useI18n';

const props = defineProps({
    record: { type: Object, required: true },
    report: { type: Object, required: true },
    names: { type: Object, required: true },
    gaps: { type: Array, required: true },
    check: { type: Object, required: true },
    urls: { type: Object, required: true },
    document: { type: Object, required: true },
});

const { t } = useI18n();
const { when } = useDateTime();
const lookup = useForm({ hash: '' });

const header = computed(() => props.report.header);
const nameOf = (id) => props.names[id] ?? id;

const facts = computed(() => [
    { term: t('production.report.facts.batch'), value: `${props.record.batch_number} · ${props.record.order_code}`, mono: true },
    { term: t('production.report.facts.formula'), value: `${header.value.formulaCode} · ${props.record.formula_name} · ${t('formulas.version_short', { version: header.value.formulaVersion })}` },
    { term: t('production.report.facts.version_hash'), key: 'version_hash' },
    { term: t('production.report.facts.data_version'), key: 'data_version' },
    { term: t('production.report.facts.engine_version'), key: 'engine_version' },
    { term: t('production.report.facts.input_hash'), key: 'input_hash' },
    { term: t('production.report.facts.output_hash'), key: 'output_hash' },
    { term: t('production.report.facts.issued'), value: `${when(props.record.issued_at)}${props.record.issued_by ? ` · ${props.record.issued_by}` : ''}` },
]);

const lineColumns = computed(() => [
    { key: 'material', label: t('production.report.columns.material') },
    { key: 'percent', label: t('production.report.columns.percent') },
    { key: 'mass', label: t('production.report.columns.mass') },
]);
const valueColumns = computed(() => [
    { key: 'name', label: t('production.report.columns.material') },
    { key: 'value', label: t('production.report.columns.value') },
]);
const sourceColumns = computed(() => [
    { key: 'sourceId', label: t('production.report.columns.source') },
    { key: 'confidences', label: t('production.report.columns.confidence') },
    { key: 'labels', label: t('production.report.columns.labels'), hideBelow: 'md' },
]);

const valueRows = (values) => values.map((v) => ({ key: v.key, name: t(`production.report.keys.${v.key}`), text: `${v.display} ${v.displayUnit}` }));
const costRows = computed(() => valueRows(props.report.cost));
const batchRows = computed(() => valueRows(props.report.batch));
const lineRows = computed(() => props.report.formula.lines.map((l) => ({ id: l.materialId, name: nameOf(l.materialId), percent: l.percentDisplay, mass: l.massDisplay })));
const residual = computed(() => props.report.formula.massRounding?.hasResidual ? props.report.formula.massRounding.residual : null);

function open() {
    lookup.get(props.urls.verify, { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('production.report.title', { batch: record.batch_number })" />
    <PreviewShell :document="document" :title="t('production.report.title', { batch: record.batch_number })" :description="t('production.report.description')">
        <template #actions>
            <Button variant="ghost" :href="record.batch_url" icon="ph:arrow-right">{{ t('production.report.back_to_batch') }}</Button>
        </template>

        <div class="flex flex-col gap-4" data-testid="batch-report" :data-hash="report.reportHash" :data-draft="report.draft ? 'yes' : 'no'">
            <Alert v-if="report.draft" tone="warning" icon="ph:warning" data-testid="report-draft">{{ t('production.report.draft_notice') }}</Alert>
            <EngineMissing v-if="gaps.length" :missing="gaps" />

            <Card>
                <template #title><span class="flex items-center gap-2">{{ t('production.report.card_title') }}<Badge :tone="report.draft ? 'warning' : 'success'" size="sm">{{ t(report.draft ? 'production.report.draft' : 'production.report.signed') }}</Badge></span></template>
                <DescriptionList :items="facts" :columns="2">
                    <template #version_hash><bdi dir="ltr" class="break-all font-mono text-label">{{ header.formulaVersionHash }}</bdi></template>
                    <template #data_version><bdi dir="ltr" class="break-all font-mono text-label">{{ header.datasetVersion }}</bdi></template>
                    <template #engine_version><bdi dir="ltr" class="font-mono text-label">{{ header.engineVersion }}</bdi></template>
                    <template #input_hash><bdi dir="ltr" class="break-all font-mono text-label">{{ header.inputHash }}</bdi></template>
                    <template #output_hash><bdi dir="ltr" class="break-all font-mono text-label">{{ header.outputHash }}</bdi></template>
                </DescriptionList>
            </Card>

            <Card>
                <DataTable :columns="lineColumns" :rows="lineRows" row-key="id" flush :title="t('production.report.formula_title')" data-testid="report-lines">
                    <template #cell-material="{ row }">{{ row.name }}</template>
                    <template #cell-percent="{ row }"><bdi dir="ltr" class="tnum" :data-percent="row.id">{{ row.percent }}</bdi></template>
                    <template #cell-mass="{ row }"><bdi v-if="row.mass !== null" dir="ltr" class="tnum" :data-mass="row.id">{{ row.mass }}</bdi><span v-else class="text-ink-3">{{ t('common.no_data') }}</span></template>
                </DataTable>
                <p class="mt-3 text-label text-ink-2">
                    {{ t('production.report.percent_sum') }}: <bdi dir="ltr" class="tnum" data-testid="percent-sum">{{ report.formula.percentSumDisplay }}</bdi>
                    <template v-if="report.formula.totalMassDisplay"> · {{ t('production.report.total_mass') }}: <bdi dir="ltr" class="tnum" data-testid="total-mass">{{ report.formula.totalMassDisplay }} {{ t('production.units.g') }}</bdi></template>
                </p>
                <p v-if="residual" class="mt-1 text-label text-ink-3">{{ t('production.report.rounding_residual', { residual }) }}</p>
            </Card>

            <Card v-if="costRows.length">
                <DataTable :columns="valueColumns" :rows="costRows" row-key="key" flush :title="t('production.report.cost_title')" data-testid="report-cost">
                    <template #cell-value="{ row }"><bdi dir="ltr" class="tnum" :data-key="row.key">{{ row.text }}</bdi></template>
                </DataTable>
            </Card>

            <Card v-if="batchRows.length">
                <DataTable :columns="valueColumns" :rows="batchRows" row-key="key" flush :title="t('production.report.batch_title')" data-testid="report-batch">
                    <template #cell-value="{ row }"><bdi dir="ltr" class="tnum" :data-key="row.key">{{ row.text }}</bdi></template>
                </DataTable>
            </Card>

            <Card v-if="report.sources.length">
                <DataTable :columns="sourceColumns" :rows="report.sources" row-key="sourceId" flush :mobile-columns="['sourceId', 'confidences']" :title="t('production.report.sources_title')" data-testid="report-sources">
                    <template #cell-sourceId="{ row }"><span class="break-all font-mono text-label"><bdi dir="ltr">{{ row.sourceId }}</bdi></span></template>
                    <template #cell-confidences="{ row }"><span class="flex flex-wrap gap-1"><Badge v-for="c in row.confidences" :key="c" tone="neutral" size="sm" mono>{{ c.split('_')[0] }}</Badge></span></template>
                    <template #cell-labels="{ row }">{{ row.labels.join(' · ') }}</template>
                </DataTable>
            </Card>

            <Card :title="t('production.report.verify.title')" :description="t('production.report.verify.description')" class="print:hidden" data-testid="report-verification" :data-verified="check.verified ? 'yes' : 'no'">
                <Alert :tone="check.verified ? 'success' : 'danger'" :icon="check.verified ? 'ph:seal-check' : 'ph:seal-warning'" data-testid="verify-result">{{ t(check.verified ? 'production.report.verify.ok' : 'production.report.verify.failed') }}</Alert>
                <dl class="mt-3 grid gap-1 break-all text-label text-ink-2">
                    <div><dt class="inline">{{ t('production.report.verify.stored') }}: </dt><dd class="inline"><bdi dir="ltr" class="font-mono" data-testid="verify-stored">{{ check.storedHash }}</bdi></dd></div>
                    <div><dt class="inline">{{ t('production.report.verify.body') }}: </dt><dd class="inline"><bdi dir="ltr" class="font-mono" data-testid="verify-body">{{ check.bodyHash }}</bdi></dd></div>
                    <div><dt class="inline">{{ t('production.report.verify.recomputed') }}: </dt><dd class="inline"><bdi dir="ltr" class="font-mono" data-testid="verify-recomputed">{{ check.recomputedHash ?? t('common.no_data') }}</bdi></dd></div>
                </dl>
                <form class="mt-4 flex flex-wrap items-end gap-2" data-testid="verify-lookup" @submit.prevent="open">
                    <FormField :label="t('production.report.verify.lookup_label')" :error="lookup.errors.hash" class="min-w-0 flex-1"><Input v-model="lookup.hash" ltr maxlength="64" data-testid="verify-hash" /></FormField>
                    <Button type="submit" variant="secondary" icon="ph:magnifying-glass" :loading="lookup.processing">{{ t('production.report.verify.lookup_submit') }}</Button>
                </form>
            </Card>
        </div>
    </PreviewShell>
</template>
