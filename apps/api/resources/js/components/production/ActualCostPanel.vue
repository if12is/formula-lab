<script setup>
/**
 * Q-06: the actual cost of the batch at actual purchase prices against the calculated (approved) cost, as the engine worked it out: the price of
 * every line with the source it came from (delivered cost, weighted-average purchase price, the cost recorded on a packaging line, or the stored
 * quote when the owner enabled that fallback and then flagged), the totals, the variance without a verdict until the owner sets a threshold, the
 * gaps that stop the total, and the history of recorded runs. A figure opens its whole calculation. Shown only to a person who sees costs.
 */
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { Alert, Badge, Button, Card, DataTable, DescriptionList } from '@kit';
import EngineMissing from '../explain/EngineMissing.vue';
import ExplainableNum from '../explain/ExplainableNum.vue';
import Num from '../Num.vue';
import VarianceFigure from './VarianceFigure.vue';
import { useDateTime } from '../../composables/useDateTime';
import { useEngineText } from '../../composables/useEngineText';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    actualCost: { type: Object, required: true },
});

const { t } = useI18n();
const { when } = useDateTime();
const { reasonOf } = useEngineText();

const SIGNED = { signDisplay: 'exceptZero' };
const report = computed(() => props.actualCost.report ?? null);
const mode = computed(() => props.actualCost.mode);
const settings = computed(() => props.actualCost.settings);
const span = computed(() => props.actualCost.window);

const lineColumns = computed(() => [
    { key: 'line', label: t('production.actual_cost.columns.line') },
    { key: 'quantity', label: t('production.actual_cost.columns.quantity'), hideBelow: 'md' },
    { key: 'price', label: t('production.actual_cost.columns.price'), hideBelow: 'md' },
    { key: 'source', label: t('production.actual_cost.columns.source') },
    { key: 'cost', label: t('production.actual_cost.columns.cost') },
    { key: 'variance', label: t('production.actual_cost.columns.variance'), hideBelow: 'lg' },
]);
const historyColumns = computed(() => [
    { key: 'at', label: t('production.actual_cost.history_columns.when') },
    { key: 'by', label: t('production.actual_cost.history_columns.by'), hideBelow: 'md' },
    { key: 'per_unit', label: t('production.actual_cost.history_columns.per_unit') },
    { key: 'variance', label: t('production.actual_cost.history_columns.variance') },
    { key: 'state', label: t('production.actual_cost.history_columns.state'), hideBelow: 'md' },
]);

const totalsItems = computed(() => (report.value?.totals ? [
    { term: t('production.actual_cost.materials'), key: 'materials' },
    { term: t('production.actual_cost.packaging'), key: 'packaging' },
    { term: t('production.actual_cost.conversion'), key: 'conversion' },
    { term: t('production.actual_cost.total'), key: 'total' },
    { term: t('production.actual_cost.per_unit'), key: 'per_unit' },
    ...(report.value.calculated ? [
        { term: t('production.actual_cost.calculated_total'), key: 'calculated_total' },
        { term: t('production.actual_cost.calculated_unit'), key: 'calculated_unit' },
    ] : []),
] : []));

const unitLabel = (costUnit) => t(costUnit === 'kg' ? 'production.actual_cost.per_kg' : 'production.actual_cost.per_piece');
const quantityOf = (line) => `${line.quantity} ${t(`production.units.${line.costUnit === 'kg' ? 'kg' : 'unit'}`)}`;

function record() {
    router.post(props.actualCost.urls.record, {}, { preserveScroll: true });
}
</script>

<template>
    <Card :title="t('production.actual_cost.title')" :description="t('production.actual_cost.description')" data-testid="actual-cost-card" :data-mode="mode" :data-state="report ? (report.ok ? 'ok' : 'incomplete') : 'none'">
        <div class="flex flex-col gap-4">
            <Alert v-if="mode === 'live'" tone="info" icon="ph:eye" :title="t('production.actual_cost.live_title')" data-testid="actual-cost-live">{{ t('production.actual_cost.live_description') }}</Alert>
            <Alert v-else-if="mode === 'not_recorded'" tone="warning" icon="ph:hourglass" :title="t('production.actual_cost.not_recorded_title')" data-testid="actual-cost-not-recorded">
                <p class="mb-3">{{ t('production.actual_cost.not_recorded_description') }}</p>
                <Button icon="ph:calculator" data-testid="record-actual-cost" @click="record">{{ t('production.actual_cost.record') }}</Button>
            </Alert>
            <div v-else class="flex flex-wrap items-center justify-between gap-3" data-testid="actual-cost-recorded">
                <span class="text-label text-ink-3">{{ t('production.actual_cost.recorded_note', { when: when(actualCost.recorded.at), by: actualCost.recorded.by ?? '' }) }}</span>
                <span class="flex flex-col items-end gap-1">
                    <Button variant="secondary" icon="ph:arrows-clockwise" data-testid="rerecord-actual-cost" @click="record">{{ t('production.actual_cost.rerecord') }}</Button>
                    <span class="text-label text-ink-3">{{ t('production.actual_cost.rerecord_hint') }}</span>
                </span>
            </div>

            <template v-if="report">
                <div class="rounded-lg border border-line bg-surface-2 p-3" data-testid="actual-cost-method">
                    <p class="type-h6 mb-2 text-ink">{{ t('production.actual_cost.method_title') }}</p>
                    <ul class="flex list-disc flex-col gap-1 ps-5 text-label text-ink-2">
                        <li>{{ t('production.actual_cost.method_order') }}</li>
                        <li data-testid="method-window">{{ span.from ? t('production.actual_cost.method_window', { from: span.from, to: span.to }) : t('production.actual_cost.method_window_open', { to: span.to }) }}</li>
                        <li>{{ t('production.actual_cost.method_average') }}</li>
                        <li data-testid="method-fallback" :data-on="report.allowQuoteFallback">{{ t(report.allowQuoteFallback ? 'production.actual_cost.method_fallback_on' : 'production.actual_cost.method_fallback_off') }}</li>
                        <li data-testid="method-approval">{{ actualCost.approval ? t('production.actual_cost.method_approval', { when: when(actualCost.approval.approved_at) }) : t('production.actual_cost.method_no_approval') }}</li>
                        <li data-testid="method-threshold" :data-set="report.thresholdPct !== null">{{ report.thresholdPct === null ? t('production.actual_cost.threshold_not_set') : t('production.actual_cost.threshold_is', { pct: report.thresholdPct }) }}</li>
                    </ul>
                </div>

                <div v-if="actualCost.gaps.length" data-testid="actual-cost-gaps">
                    <EngineMissing :missing="actualCost.gaps" />
                </div>

                <DataTable :columns="lineColumns" :rows="report.lines" row-key="id" flush :mobile-columns="['line', 'source', 'cost']" :title="t('production.actual_cost.lines_title')">
                    <template #cell-line="{ row }">
                        <span class="flex flex-col"><span class="text-ink" data-testid="cost-line" :data-line="row.id" :data-ok="row.ok">{{ row.label }}</span><span v-if="row.kind === 'packaging'" class="text-label text-ink-3">{{ t('enums.batch_line_kind.packaging') }}</span></span>
                    </template>
                    <template #cell-quantity="{ row }"><bdi v-if="row.quantity" dir="ltr" class="tnum">{{ quantityOf(row) }}</bdi><span v-else class="text-ink-3">—</span></template>
                    <template #cell-price="{ row }">
                        <span v-if="row.unitCost" class="flex flex-col"><span class="tnum" :data-price="row.id"><bdi dir="ltr">{{ row.unitCost }} {{ unitLabel(row.costUnit) }}</bdi></span><span v-if="row.pricedOn" class="text-label text-ink-3">{{ t('production.actual_cost.price_date', { date: row.pricedOn }) }}</span></span>
                        <Badge v-else tone="warning" icon="ph:warning" size="sm" :data-price="row.id">{{ t('production.actual_cost.no_price') }}</Badge>
                    </template>
                    <template #cell-source="{ row }">
                        <span class="flex flex-col gap-1">
                            <span v-if="row.source" class="flex flex-wrap items-center gap-1" :data-source="row.id" :data-source-kind="row.source">
                                <Badge :tone="row.fallback ? 'warning' : 'neutral'" size="sm">{{ t(`enums.cost_price_source.${row.source}`) }}</Badge>
                                <Badge v-if="row.fallback" tone="warning" icon="ph:warning" size="sm" :data-fallback="row.id">{{ t('production.actual_cost.fallback') }}</Badge>
                                <bdi v-if="row.ref" dir="ltr" class="text-label text-ink-3">{{ row.ref }}</bdi>
                            </span>
                            <span v-for="skipped in row.skipped" :key="skipped.source" class="text-label text-ink-3" :data-skipped="`${row.id}:${skipped.source}`">{{ t('production.actual_cost.skipped') }}: {{ t(`enums.cost_price_source.${skipped.source}`) }} — {{ reasonOf({ reason: skipped.reason }) }}</span>
                        </span>
                    </template>
                    <template #cell-cost="{ row }">
                        <ExplainableNum v-if="row.cost" :traced="row.cost" :decimals="2" :label="row.label" :sources="actualCost.sources" :entities="actualCost.entities"><template #suffix> {{ t('production.units.egp') }}</template></ExplainableNum>
                        <span v-else class="text-ink-3">—</span>
                    </template>
                    <template #cell-variance="{ row }">
                        <span v-if="row.variance" class="flex flex-col gap-1">
                            <VarianceFigure :amount="row.variance.amount.value" :pct="row.variance.pctDisplay" :direction="row.variance.direction" :verdict="row.variance.verdict" />
                            <span class="text-label text-ink-3" :data-variance-split="row.id">{{ t('production.actual_cost.columns.price_variance') }}: <Num :value="row.variance.rateVariance" :decimals="2" :options="SIGNED" /> · {{ t('production.actual_cost.columns.quantity_variance') }}: <Num :value="row.variance.quantityVariance" :decimals="2" :options="SIGNED" /></span>
                        </span>
                        <span v-else-if="row.ok && row.varianceReason" class="text-label text-ink-3">{{ reasonOf({ reason: row.varianceReason }) }}</span>
                        <span v-else class="text-ink-3">—</span>
                    </template>
                </DataTable>

                <div v-if="report.totals" class="flex flex-col gap-3" data-testid="actual-cost-totals">
                    <DescriptionList :items="totalsItems" :columns="3">
                        <template #materials><ExplainableNum :traced="report.totals.materials" :decimals="2" :label="t('production.actual_cost.materials')" :sources="actualCost.sources"><template #suffix> {{ t('production.units.egp') }}</template></ExplainableNum></template>
                        <template #packaging><ExplainableNum :traced="report.totals.packaging" :decimals="2" :label="t('production.actual_cost.packaging')" :sources="actualCost.sources"><template #suffix> {{ t('production.units.egp') }}</template></ExplainableNum></template>
                        <template #conversion><Num :value="report.totals.conversion.value" :decimals="2"><template #suffix> {{ t('production.units.egp') }}</template></Num></template>
                        <template #total><span data-result="batch_total"><ExplainableNum :traced="report.totals.total" :decimals="2" :label="t('production.actual_cost.explain_total')" :sources="actualCost.sources"><template #suffix> {{ t('production.units.egp') }}</template></ExplainableNum></span></template>
                        <template #per_unit><span data-result="actual_unit_cost"><ExplainableNum :traced="report.totals.perUnit" :decimals="4" :label="t('production.actual_cost.per_unit')" :sources="actualCost.sources"><template #suffix> {{ t('production.units.egp') }}</template></ExplainableNum></span></template>
                        <template v-if="report.calculated" #calculated_total><ExplainableNum :traced="report.calculated.total" :decimals="2" :label="t('production.actual_cost.calculated_total')" :sources="actualCost.sources"><template #suffix> {{ t('production.units.egp') }}</template></ExplainableNum></template>
                        <template v-if="report.calculated" #calculated_unit><Num :value="report.calculated.perUnit" :decimals="4"><template #suffix> {{ t('production.units.egp') }}</template></Num></template>
                    </DescriptionList>
                    <div class="flex flex-wrap items-center gap-3" data-testid="actual-cost-variance">
                        <span class="text-ink-2">{{ t('production.actual_cost.variance') }}:</span>
                        <VarianceFigure v-if="report.variance" :amount="report.variance.amount.value" :pct="report.variance.pctDisplay" :direction="report.variance.direction" :verdict="report.variance.verdict" />
                        <span v-else class="text-label text-ink-3">{{ reasonOf({ reason: report.varianceReason }) }}</span>
                        <span v-if="report.variance && report.variance.verdict === null" class="text-label text-ink-3" data-testid="no-verdict">{{ t('production.actual_cost.verdict_none') }}</span>
                    </div>
                </div>
                <p class="break-all text-label text-ink-3" data-testid="actual-cost-hashes"><bdi dir="ltr" class="font-mono">{{ t('production.actual_cost.hashes', { input: report.inputHash.slice(0, 12), output: report.outputHash.slice(0, 12) }) }}</bdi></p>
            </template>

            <div v-if="actualCost.history?.length" data-testid="actual-cost-history">
                <p class="type-h6 mb-1 text-ink">{{ t('production.actual_cost.history_title') }}</p>
                <p class="mb-2 text-label text-ink-3">{{ t('production.actual_cost.history_description') }}</p>
                <DataTable :columns="historyColumns" :rows="actualCost.history" row-key="id" flush :mobile-columns="['at', 'per_unit', 'variance']" :title="t('production.actual_cost.history_title')">
                    <template #cell-at="{ row }">{{ when(row.at) }}</template>
                    <template #cell-by="{ row }">{{ row.by ?? '—' }}</template>
                    <template #cell-per_unit="{ row }"><Num :value="row.per_unit" :decimals="4" /></template>
                    <template #cell-variance="{ row }"><VarianceFigure :amount="row.variance_amount" :pct="row.variance_pct" :direction="row.direction" /></template>
                    <template #cell-state="{ row }"><Badge :tone="row.complete ? 'success' : 'warning'" dot size="sm">{{ t(row.complete ? 'production.actual_cost.complete' : 'production.actual_cost.incomplete') }}</Badge></template>
                </DataTable>
            </div>
        </div>
    </Card>
</template>
