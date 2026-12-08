<script setup>
/**
 * The regulatory screening of a formula against the imported CosIng annexes (II, III, V, VI) and IFRA standards (N-03, M-05, N-10). The
 * engine decides (evaluateReferenceCompliance); this only shows what it returned: per substance that is in the formula, PASS / FAIL, or
 * UNKNOWN with "cannot evaluate" and the reason, always with the source row (annex and entry, or IFRA standard and category), its
 * version and confidence level. A row that cannot be compared is never a pass, and what the tables cannot settle is said, not hidden.
 *
 *   <ReferenceBlock :status="reference.status.value" :result="reference.result.value" :ifra-category="ifraCategory" :label-of="draft.labelOf" ... />
 */
import { computed } from 'vue';
import { Alert, Badge, Button, DataTable } from '@kit';
import { path } from '../../lib/routes';
import { useI18n } from '../../composables/useI18n';
import ExplainableNum from '../explain/ExplainableNum.vue';
import Num from '../Num.vue';
import StatusBadge from '../StatusBadge.vue';

const props = defineProps({
    /** 'idle' | 'loading' | 'ready' | 'error' (useReferenceScreening). */
    status: { type: String, required: true },
    /** { ok, report, cosingApplies } or { ok: false, missing }, null while the rows are loading. */
    result: { type: Object, default: null },
    ifraCategory: { type: String, default: '' },
    entities: { type: Object, default: () => ({}) },
    sources: { type: Object, default: () => ({}) },
});

const { t, has } = useI18n();

const report = computed(() => (props.result?.ok ? props.result.report : null));
const verdicts = computed(() => report.value?.verdicts ?? []);

const columns = computed(() => [
    { key: 'substance', label: t('compliance.reference.columns.substance') },
    { key: 'status', label: t('compliance.reference.columns.status') },
    { key: 'value', label: t('compliance.reference.columns.value'), align: 'end' },
    { key: 'detail', label: t('compliance.reference.columns.detail') },
]);

const rows = computed(() => verdicts.value.map((verdict) => ({ ...verdict, key: verdict.id })));

/** "Annex III, entry 12" or "IFRA_STD_021, category 4": the source row of the verdict. */
function sourceRow(verdict) {
    const p = verdict.provenance;

    if (p.dataset === 'cosing') {
        return t('compliance.reference.labels.annex_ref', { annex: p.annex, ref: p.refNumber });
    }

    return p.ifraCategory
        ? t('compliance.reference.labels.ifra_ref', { standard: p.standardKey, category: p.ifraCategory })
        : t('compliance.reference.labels.ifra_ref_any', { standard: p.standardKey });
}

const reasonOf = (verdict) => {
    const key = (verdict.cannotEvaluate ?? '').replace(/^reference\./, '');

    return has(`compliance.reference.reasons.${key}`) ? t(`compliance.reference.reasons.${key}`) : verdict.cannotEvaluate;
};

/** The facts of the source row that qualify the verdict, as stored (conditions, product type, remarks, notes). */
function facts(verdict) {
    const p = verdict.provenance;
    const labels = [
        [p.rawLimit, 'raw_limit'],
        [p.productTypeText, 'product_type'],
        [p.conditions, 'conditions'],
        [p.other, 'other'],
        [p.notes, 'notes'],
    ];

    return labels.filter(([text]) => text).map(([text, key]) => ({ key, text: t(`compliance.reference.labels.${key}`, { text }) }));
}

const clip = (text, size = 240) => (text.length > size ? `${text.slice(0, size)}...` : text);
const versionOf = (verdict) => verdict.provenance.documentVersion ?? t('common.no_data');
const warnings = computed(() => report.value?.warnings ?? []);
</script>

<template>
    <div class="flex flex-col gap-3" data-testid="reference-block">
        <div class="flex flex-wrap items-center gap-2">
            <h3 class="type-h6 text-ink">{{ t('compliance.reference.title') }}</h3>
            <span class="ms-auto flex items-center gap-2">
                <StatusBadge v-if="report" kind="check_status" :status="report.overall" data-testid="reference-overall" />
                <StatusBadge v-else-if="status === 'error'" kind="check_status" status="UNKNOWN" data-testid="reference-overall" />
                <Button :href="path('compliance.reference.coverage')" variant="link" size="sm" icon="ph:arrow-square-out" data-testid="reference-coverage-link">{{ t('compliance.reference.coverage_link') }}</Button>
            </span>
        </div>
        <p class="max-w-prose text-label text-ink-3">{{ t('compliance.reference.description') }}</p>
        <Alert tone="info" icon="ph:info" data-testid="reference-partial">{{ t('compliance.reference.partial_notice') }}</Alert>

        <p v-if="status === 'loading'" class="text-label text-ink-3" data-testid="reference-loading" role="status">{{ t('compliance.reference.loading') }}</p>
        <Alert v-else-if="status === 'error'" tone="danger" icon="ph:warning" data-testid="reference-error">{{ t('compliance.reference.error') }}</Alert>

        <template v-else-if="report">
            <Alert v-if="!result.cosingApplies" tone="info" icon="ph:info" data-testid="reference-cosing-skipped">{{ t('compliance.reference.cosing_not_applicable') }}</Alert>
            <Alert v-if="verdicts.some((v) => v.provenance.dataset === 'ifra') && !report.ifraCategory" tone="warning" icon="ph:info" data-testid="reference-ifra-category-none">{{ t('compliance.reference.ifra_category_none') }}</Alert>
            <p v-else-if="report.ifraCategory" class="text-label text-ink-3" data-testid="reference-ifra-category">{{ t('compliance.reference.ifra_category_used', { category: report.ifraCategory }) }}</p>

            <Alert v-if="verdicts.length === 0" tone="info" icon="ph:check-circle" data-testid="reference-none-found">{{ t('compliance.reference.none_found') }}</Alert>
            <DataTable v-else :columns="columns" :rows="rows" row-key="key" :mobile-columns="['substance', 'status', 'detail']" :caption="t('compliance.reference.title')" :row-tone="(row) => (row.status === 'FAIL' ? 'danger' : null)">
                <template #cell-substance="{ row }">
                    <span class="flex flex-col gap-0.5" :data-reference-verdict="row.id" :data-status="row.status" :data-cannot-evaluate="row.cannotEvaluate ? 'true' : 'false'">
                        <span class="font-semibold text-ink">{{ row.provenance.substance }}</span>
                        <bdi dir="ltr" class="font-mono text-label text-ink-3">{{ row.cas.join(', ') }}</bdi>
                        <span class="text-label text-ink-2">{{ t(`compliance.reference.kinds.${row.kind}`) }}</span>
                        <span class="flex flex-wrap items-center gap-1 text-label text-ink-3" data-testid="reference-source">
                            <bdi dir="ltr">{{ sourceRow(row) }}</bdi>
                            <Badge tone="neutral" size="sm" mono>{{ versionOf(row) }}</Badge>
                            <Badge v-if="row.provenance.amendment" tone="neutral" size="sm">{{ t('compliance.reference.labels.amendment', { amendment: row.provenance.amendment }) }}</Badge>
                            <Badge tone="neutral" size="sm" data-testid="reference-confidence">{{ t(`enums.confidence.${row.provenance.confidence}`) }}</Badge>
                        </span>
                    </span>
                </template>
                <template #cell-status="{ row }"><StatusBadge kind="check_status" :status="row.status" /></template>
                <template #cell-value="{ row }">
                    <span class="flex flex-col items-end gap-0.5">
                        <span v-if="row.value" class="flex items-baseline gap-1 whitespace-nowrap" data-testid="reference-value">
                            <span v-if="!row.valueComplete" class="text-label text-ink-3">{{ t('compliance.reference.labels.at_least') }}</span>
                            <ExplainableNum :traced="row.value" :label="row.provenance.substance" :entities="entities" :sources="sources" />
                            <span class="text-label text-ink-3">%</span>
                        </span>
                        <span v-if="row.cannotEvaluate" class="text-label text-ink-3" data-testid="reference-limit">{{ row.limit ?? t('common.no_data') }}</span>
                        <span v-else-if="row.limit !== null" class="flex items-baseline gap-1 whitespace-nowrap text-label text-ink-3" data-testid="reference-limit">
                            ≤ <ExplainableNum :traced="row.limitTraced" :label="t('compliance.reference.labels.limit')" :entities="entities" :sources="sources" /> %
                        </span>
                        <span v-else class="text-label text-ink-3" data-testid="reference-limit">{{ t('compliance.reference.labels.forbidden') }}</span>
                        <span v-if="row.margin" class="flex items-baseline gap-1 whitespace-nowrap text-label text-ink-3"><Num :value="row.margin.value" /> %</span>
                    </span>
                </template>
                <template #cell-detail="{ row }">
                    <div class="flex flex-col gap-1 text-label text-ink-2" data-testid="reference-detail">
                        <p v-if="row.cannotEvaluate" class="font-semibold" data-testid="reference-reason">{{ reasonOf(row) }}</p>
                        <p v-if="row.group" class="text-ink-3" data-testid="reference-group">
                            {{ t('compliance.reference.labels.group_sum', { sum: row.group.sumRatio }) }}
                            <span class="block">{{ t('compliance.reference.labels.group_reading') }}</span>
                        </p>
                        <p v-if="row.provenance.basis" class="text-ink-3">{{ t('compliance.reference.labels.basis', { basis: row.provenance.basis }) }}</p>
                        <p v-if="row.provenance.basisOrigin === 'owner_decision' && !row.provenance.basisVerified" class="font-semibold text-warning-ink" data-testid="reference-basis-owner-decision">
                            {{ t('compliance.reference.labels.basis_owner_decision') }}
                            <bdi v-if="row.provenance.basisDecidedAt" dir="ltr" class="font-normal text-ink-3">({{ row.provenance.basisDecidedAt }})</bdi>
                        </p>
                        <p v-for="fact in facts(row)" :key="fact.key" class="text-ink-3">{{ clip(fact.text) }}</p>
                    </div>
                </template>
            </DataTable>
            <ul v-if="warnings.length" class="list-disc ps-5 text-label text-ink-3">
                <li v-for="warning in warnings" :key="warning">{{ has(`engine.${warning.split(':')[0]}`) ? t(`engine.${warning.split(':')[0]}`) : warning }}</li>
            </ul>
        </template>
    </div>
</template>
