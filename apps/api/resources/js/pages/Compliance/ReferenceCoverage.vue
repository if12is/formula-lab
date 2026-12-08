<script setup>
/**
 * What the engine enforces of the imported CosIng and IFRA tables (N-03, M-05, N-10): per source (annex, IFRA cells, IFRA whole
 * standards) how many rows became rules, how many say "no restriction" or are retired, and how many cannot be evaluated and why. The
 * counts come from the engine's own pass over the imported rows; nothing is added by hand. The decisions the screening rests on (the
 * CosIng percent basis, the IFRA basis and its source, the cosmetic family groups) are stated at the top.
 */
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { Alert, Badge, Button, Card, DataTable, EmptyState, PageHeader } from '@kit';
import { path } from '../../lib/routes';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    coverage: { type: Object, required: true },
});

const { t, has } = useI18n();

const tally = computed(() => props.coverage.tally ?? []);
const settings = computed(() => props.coverage.settings);
const cosingBasis = computed(() => settings.value.cosingPercentBasis);
const ifraBasis = computed(() => settings.value.ifraPercentBasis);

const columns = computed(() => [
    { key: 'source', label: t('compliance.reference.coverage.columns.source') },
    { key: 'rows', label: t('compliance.reference.coverage.columns.rows'), align: 'end' },
    { key: 'enforceable', label: t('compliance.reference.coverage.columns.enforceable'), align: 'end' },
    { key: 'noRestriction', label: t('compliance.reference.coverage.columns.no_restriction'), align: 'end', hideBelow: 'md' },
    { key: 'retired', label: t('compliance.reference.coverage.columns.retired'), align: 'end', hideBelow: 'md' },
    { key: 'blocked', label: t('compliance.reference.coverage.columns.cannot_evaluate'), align: 'end' },
]);

const rows = computed(() => tally.value.map((entry) => ({
    ...entry,
    key: `${entry.dataset}:${entry.group}`,
    blocked: Object.values(entry.cannotEvaluate).reduce((sum, count) => sum + count, 0),
})));

const groupLabel = (entry) => t(`compliance.reference.coverage.groups.${entry.dataset}.${entry.group}`);
const reasonKey = (reason) => reason.replace(/^reference\./, '');
const reasonShort = (reason) => (has(`compliance.reference.coverage.reasons_short.${reasonKey(reason)}`) ? t(`compliance.reference.coverage.reasons_short.${reasonKey(reason)}`) : reason);
const reasonLong = (reason) => (has(`compliance.reference.reasons.${reasonKey(reason)}`) ? t(`compliance.reference.reasons.${reasonKey(reason)}`) : reason);
const clip = (text, size = 120) => (text.length > size ? `${text.slice(0, size)}...` : text);
const breakdown = (entry) => Object.entries(entry.cannotEvaluate).sort(([, a], [, b]) => b - a);

const cosingGroupsText = computed(() => settings.value.cosingFamilyGroups.map((group) => t(`families.groups.${group}`)).join(t('common.list_separator')));
</script>

<template>
    <Head :title="t('compliance.reference.coverage.title')" />
    <div class="kit-page is-full">
        <PageHeader :title="t('compliance.reference.coverage.title')" :description="t('compliance.reference.coverage.description')">
            <template #actions>
                <Button :href="path('reference-data.show', { view: 'cosing' })" variant="secondary" icon="ph:database" data-testid="coverage-reference-data">{{ t('compliance.reference.coverage.reference_data') }}</Button>
                <Button :href="path('compliance.index')" variant="secondary" icon="ph:arrow-right">{{ t('compliance.reference.coverage.back') }}</Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-4">
            <Card :title="t('compliance.reference.coverage.settings_title')" data-testid="coverage-settings">
                <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-[minmax(0,12rem)_minmax(0,1fr)]">
                    <dt class="font-semibold text-ink">{{ t('compliance.reference.coverage.cosing_basis') }}</dt>
                    <dd class="text-ink-2" data-testid="coverage-cosing-basis">
                        <Alert v-if="!cosingBasis" tone="warning" icon="ph:warning">{{ t('compliance.reference.coverage.cosing_basis_undecided') }}</Alert>
                        <template v-else>
                            {{ t('compliance.reference.coverage.cosing_basis_decided', { basis: cosingBasis.basis, reference: cosingBasis.reference }) }}
                            <Alert v-if="cosingBasis.origin === 'owner_decision' && !cosingBasis.verified" tone="warning" icon="ph:warning" data-testid="coverage-cosing-basis-owner-decision">{{ t('compliance.reference.labels.basis_owner_decision') }} ({{ cosingBasis.decidedAt }})</Alert>
                        </template>
                    </dd>
                    <dt class="font-semibold text-ink">{{ t('compliance.reference.coverage.ifra_basis') }}</dt>
                    <dd class="text-ink-2" data-testid="coverage-ifra-basis">
                        <template v-if="ifraBasis">{{ t('compliance.reference.coverage.ifra_basis_value', { basis: ifraBasis.basis, reference: ifraBasis.reference }) }}</template>
                        <Alert v-else tone="warning" icon="ph:warning">{{ t('compliance.reference.reasons.basis_unknown') }}</Alert>
                    </dd>
                    <dt class="font-semibold text-ink">{{ t('compliance.reference.coverage.family_groups') }}</dt>
                    <dd class="text-ink-2">{{ cosingGroupsText }} <span class="block text-label text-ink-3">{{ t('compliance.reference.coverage.family_groups_note') }}</span></dd>
                    <dt class="font-semibold text-ink">{{ t('compliance.reference.coverage.versions') }}</dt>
                    <dd class="flex flex-wrap gap-1">
                        <Badge v-for="version in [...coverage.imports.cosing, ...coverage.imports.ifra]" :key="version" tone="neutral" mono>{{ version }}</Badge>
                    </dd>
                </dl>
            </Card>

            <EmptyState v-if="tally.length === 0" compact icon="ph:database" :title="t('compliance.reference.coverage.title')" :description="t('compliance.reference.coverage.none')" data-testid="coverage-empty" />
            <template v-else>
                <Card :title="t('compliance.reference.coverage.table_title')">
                    <div class="mb-3 flex flex-wrap gap-2 text-label text-ink-2">
                        <Badge tone="success" data-testid="coverage-rules-total">{{ t('compliance.reference.coverage.rules_total', { count: coverage.rules }) }}</Badge>
                        <Badge tone="warning" data-testid="coverage-gaps-total">{{ t('compliance.reference.coverage.gaps_total', { count: coverage.gaps }) }}</Badge>
                    </div>
                    <DataTable :columns="columns" :rows="rows" row-key="key" :mobile-columns="['source', 'enforceable', 'blocked']" :caption="t('compliance.reference.coverage.table_title')">
                        <template #cell-source="{ row }"><span class="font-semibold text-ink" :data-coverage-group="row.key">{{ groupLabel(row) }}</span></template>
                        <template #cell-rows="{ row }"><bdi dir="ltr" class="tnum" data-testid="coverage-rows">{{ row.rows }}</bdi></template>
                        <template #cell-enforceable="{ row }"><bdi dir="ltr" class="tnum text-success-ink" data-testid="coverage-enforceable">{{ row.enforceable }}</bdi></template>
                        <template #cell-noRestriction="{ row }"><bdi dir="ltr" class="tnum">{{ row.noRestriction }}</bdi></template>
                        <template #cell-retired="{ row }"><bdi dir="ltr" class="tnum">{{ row.retired }}</bdi></template>
                        <template #cell-blocked="{ row }">
                            <span class="flex flex-col items-end gap-1">
                                <bdi dir="ltr" class="tnum text-warning-ink" data-testid="coverage-blocked">{{ row.blocked }}</bdi>
                                <span v-for="[reason, count] in breakdown(row)" :key="reason" class="text-label text-ink-3" :data-coverage-reason="reasonKey(reason)">{{ reasonShort(reason) }}: <bdi dir="ltr" class="tnum">{{ count }}</bdi></span>
                            </span>
                        </template>
                    </DataTable>
                </Card>

                <Card :title="t('compliance.reference.coverage.substances_title')" data-testid="coverage-substances">
                    <ul class="flex flex-col divide-y divide-line">
                        <li v-for="entry in coverage.substances" :key="entry.dataset" class="flex flex-wrap items-center gap-x-4 gap-y-1 py-2">
                            <span class="min-w-24 font-semibold text-ink">{{ t(`compliance.reference.coverage.datasets.${entry.dataset}`) }}</span>
                            <Badge tone="success" :data-substances-enforceable="entry.dataset">{{ t('compliance.reference.coverage.substances_enforceable', { count: entry.enforceable }) }}</Badge>
                            <Badge tone="warning" :data-substances-blocked="entry.dataset">{{ t('compliance.reference.coverage.substances_blocked', { count: entry.cannotEvaluateOnly }) }}</Badge>
                        </li>
                    </ul>
                </Card>

                <Card v-if="coverage.samples?.length" :title="t('compliance.reference.coverage.samples_title')" data-testid="coverage-samples">
                    <div class="flex flex-col gap-4">
                        <section v-for="sample in coverage.samples" :key="`${sample.dataset}:${sample.reason}`" :data-sample-reason="reasonKey(sample.reason)">
                            <h3 class="type-h6 text-ink">{{ t(`compliance.reference.coverage.datasets.${sample.dataset}`) }}: {{ reasonLong(sample.reason) }}</h3>
                            <ul class="mt-1 flex flex-col divide-y divide-line rounded-lg border border-line">
                                <li v-for="example in sample.examples" :key="example.id" class="flex flex-wrap items-baseline gap-x-3 gap-y-1 px-3 py-2 text-label">
                                    <bdi dir="ltr" class="font-mono text-ink-3">{{ example.reference }}</bdi>
                                    <span class="font-semibold text-ink">{{ example.substance }}</span>
                                    <bdi v-if="example.cas.length" dir="ltr" class="font-mono text-ink-3">{{ example.cas.join(', ') }}</bdi>
                                    <span v-if="example.rawLimit" class="text-ink-3">{{ t('compliance.reference.coverage.sample_raw') }}: <bdi dir="ltr">{{ clip(example.rawLimit) }}</bdi></span>
                                </li>
                            </ul>
                        </section>
                    </div>
                </Card>
            </template>
        </div>
    </div>
</template>
