<script setup>
/**
 * The "actual purchase prices" tab of a material (G-06): the weighted-average price the engine works out from the Sanad purchase
 * lines of the linked product (read-only mirror), and every line with how it was treated (used, excluded and why, or missing). The
 * average opens its calculation tree; the date filter is the window it is computed over. Search, filters, sort and paging live in the
 * URL (ListFilters, useListQuery). Nothing is ever written back to Sanad.
 */
import { computed } from 'vue';
import { Alert, Badge, Button, Card, DataTable, DescriptionList, EmptyState, Pagination } from '@kit';
import ListFilters from '../list/ListFilters.vue';
import ExplainableNum from '../explain/ExplainableNum.vue';
import EngineMissing from '../explain/EngineMissing.vue';
import ConfidenceBadge from './ConfidenceBadge.vue';
import Num from '../Num.vue';
import { useEngineText } from '../../composables/useEngineText';
import { useI18n } from '../../composables/useI18n';
import { useListQuery } from '../../composables/useListQuery';

const props = defineProps({
    material: { type: Object, required: true },
    data: { type: Object, required: true },
});

const { t, has } = useI18n();
const { reasonOf } = useEngineText();
const query = useListQuery(props.data.list.schema);

const summary = computed(() => props.data.summary);
const list = computed(() => props.data.list);
const filtered = computed(() => query.activeCount.value > 0);
const tracedPrice = computed(() => (summary.value.price ? { value: summary.value.price.value, unit: 'EGP', trace: summary.value.trace } : null));
const windowText = computed(() => {
    const { from, to } = summary.value.window;

    if (!from && !to) {
        return t('purchase_prices.summary.window_all');
    }

    return t('purchase_prices.summary.window_range', { from: from ?? '…', to: to ?? '…' });
});

const facts = computed(() => [
    { term: t('purchase_prices.summary.window'), value: windowText.value },
    { term: t('purchase_prices.summary.lines'), value: t('purchase_prices.summary.lines_value', summary.value.counts) },
    ...(summary.value.totals ? [{ term: t('purchase_prices.summary.kg_total'), value: summary.value.totals.kg, mono: true }, { term: t('purchase_prices.summary.net_total'), value: summary.value.totals.net, mono: true }] : []),
]);

const columns = computed(() => [
    { key: 'date', label: t('purchase_prices.columns.date'), sortable: true },
    { key: 'supplier', label: t('purchase_prices.columns.supplier'), sortable: true, hideBelow: 'md' },
    { key: 'quantity', label: t('purchase_prices.columns.quantity'), sortable: true, align: 'end' },
    { key: 'unit_cost', label: t('purchase_prices.columns.unit_cost'), sortable: true, align: 'end', hideBelow: 'sm' },
    { key: 'price_per_kg', label: t('purchase_prices.columns.price_per_kg'), align: 'end' },
    { key: 'treatment', label: t('purchase_prices.columns.treatment') },
]);

const statusText = (status) => (has(`purchase_prices.status.${status}`) ? t(`purchase_prices.status.${status}`) : status);
const reasonText = (reason) => reasonOf({ reason });
const tone = { used: 'success', excluded: 'neutral', missing: 'warning' };
</script>

<template>
    <div class="flex flex-col gap-4" data-testid="purchase-prices">
        <p class="max-w-prose text-label text-ink-3">{{ t('purchase_prices.intro') }}</p>

        <EmptyState
            v-if="!summary.linked"
            variant="dashed"
            icon="ph:link-break"
            :title="t('purchase_prices.not_linked_title')"
            :description="t('purchase_prices.not_linked_description')"
            data-testid="purchase-not-linked"
        />

        <template v-else>
            <Card :title="t('purchase_prices.summary.title')" data-testid="purchase-summary">
                <div class="flex flex-col gap-4">
                    <div class="flex flex-wrap items-baseline gap-3">
                        <span class="type-metric text-ink" data-testid="purchase-average">
                            <ExplainableNum :traced="tracedPrice" :decimals="2" :label="t('purchase_prices.summary.average')" reason-key="purchase_prices.summary.no_average" />
                        </span>
                        <span v-if="tracedPrice" class="text-label text-ink-3">{{ t('purchase_prices.summary.unit') }}</span>
                        <ConfidenceBadge v-if="summary.price" :confidence="summary.price.confidence" />
                        <Badge v-if="summary.price" tone="info" size="sm" icon="ph:receipt">{{ t('purchase_prices.summary.source') }}</Badge>
                        <Badge v-if="summary.price" tone="neutral" size="sm">{{ t('purchase_prices.summary.dated', { date: summary.price.validFrom }) }}</Badge>
                    </div>
                    <p class="max-w-prose text-label text-ink-3">{{ t('purchase_prices.summary.note') }}</p>
                    <DescriptionList :items="facts" :columns="2" />
                    <EngineMissing v-if="summary.missing.length" :missing="summary.missing" />
                    <Alert v-if="summary.warnings.length" tone="info" icon="ph:info">
                        <ul class="list-disc ps-5"><li v-for="warning in summary.warnings" :key="warning">{{ reasonText(warning.split(':')[0]) }} <bdi dir="ltr">{{ warning.split(':')[1] }}</bdi></li></ul>
                    </Alert>
                </div>
            </Card>

            <div class="flex flex-col gap-4">
                <ListFilters :query="query" />

                <DataTable
                    :columns="columns"
                    :rows="list.rows"
                    row-key="id"
                    :mobile-columns="['date', 'quantity', 'treatment']"
                    v-model:sort="query.sort.value"
                    :busy="query.busy.value"
                    :title="t('purchase_prices.title')"
                    :count="list.meta.total"
                >
                    <template #cell-date="{ row }">
                        <span class="flex flex-col" :data-line="row.id">
                            <bdi dir="ltr" class="font-semibold text-ink">{{ row.purchase_date }}</bdi>
                            <bdi v-if="row.invoice_number" dir="ltr" class="text-label text-ink-3">{{ row.invoice_number }}</bdi>
                            <span class="text-label text-ink-3">{{ statusText(row.status) }}</span>
                        </span>
                    </template>
                    <template #cell-supplier="{ row }">{{ row.supplier ?? t('common.no_data') }}</template>
                    <template #cell-quantity="{ row }">
                        <span class="flex flex-col items-end">
                            <span><Num :value="row.quantity" /> <span class="text-label text-ink-3">{{ row.uom }}</span></span>
                            <span v-if="row.kg" class="text-label text-ink-3"><Num :value="row.kg" :decimals="2" /> {{ t('purchase_prices.kg') }}</span>
                        </span>
                    </template>
                    <template #cell-unit_cost="{ row }"><Num :value="row.unit_cost" :decimals="2" /></template>
                    <template #cell-price_per_kg="{ row }">
                        <Num v-if="row.price_per_kg" :value="row.price_per_kg" :decimals="2" />
                        <span v-else class="text-ink-3">—</span>
                    </template>
                    <template #cell-treatment="{ row }">
                        <span class="flex flex-col gap-1">
                            <Badge v-if="row.verdict" :tone="tone[row.verdict]" size="sm" :data-verdict="row.verdict" data-testid="line-verdict">{{ t(`purchase_prices.verdict.${row.verdict}`) }}</Badge>
                            <span v-if="row.reason" class="text-label text-ink-3">{{ reasonText(row.reason) }}</span>
                        </span>
                    </template>
                    <template #empty>
                        <EmptyState
                            compact
                            :icon="filtered ? 'ph:funnel-x' : 'ph:receipt'"
                            :title="filtered ? t('filters.filtered_empty_title') : t('purchase_prices.empty_title')"
                            :description="filtered ? t('filters.filtered_empty_description') : t('purchase_prices.empty_description')"
                            data-testid="purchase-empty"
                        >
                            <template v-if="filtered" #actions>
                                <Button variant="secondary" icon="ph:funnel-x" @click="query.clear()">{{ t('filters.clear_all') }}</Button>
                            </template>
                        </EmptyState>
                    </template>
                </DataTable>

                <Pagination v-model:page="query.page.value" v-model:per-page="query.per.value" :total="list.meta.total" :per-page-options="list.schema.perPageOptions" />
            </div>
        </template>
    </div>
</template>
