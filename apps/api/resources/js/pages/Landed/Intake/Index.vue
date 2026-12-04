<script setup>
/**
 * Intake of Sanad purchases (S-11): each purchase with the landed cost recorded for it (a shipment, complete or not) and how many of its lines
 * have a confirmed certificate of analysis that a person linked (a lot match alone is only "probable"). The purchases live in Sanad and are read-only here. Filtered, sorted and paged through
 * ListFilters / useListQuery (state in the URL). A row opens the purchase at intake.
 */
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { Badge, DataTable, EmptyState, PageHeader, Pagination, Button } from '@kit';
import IntakeLandedBadge from '../../../components/landed/IntakeLandedBadge.vue';
import ListFilters from '../../../components/list/ListFilters.vue';
import Num from '../../../components/Num.vue';
import { useI18n } from '../../../composables/useI18n';
import { useListQuery } from '../../../composables/useListQuery';
import { path } from '../../../lib/routes';

const props = defineProps({
    list: { type: Object, required: true },
});

const { t } = useI18n();
const query = useListQuery(props.list.schema);

const columns = computed(() => [
    { key: 'date', label: t('landed.intake.columns.date'), sortable: true },
    { key: 'supplier', label: t('landed.intake.columns.supplier'), sortable: true, hideBelow: 'md' },
    { key: 'invoice', label: t('landed.intake.columns.invoice'), sortable: true },
    { key: 'status', label: t('landed.intake.columns.status'), hideBelow: 'lg' },
    { key: 'lines', label: t('landed.intake.columns.lines'), sortable: true, hideBelow: 'lg' },
    { key: 'landed', label: t('landed.intake.columns.landed') },
    { key: 'coa', label: t('landed.intake.columns.coa'), sortable: true },
]);

const filtered = computed(() => query.activeCount.value > 0);
const coaTone = (row) => (row.coa_confirmed === row.lines_count ? 'success' : row.coa_confirmed > 0 || row.coa_pending > 0 || row.coa_probable > 0 ? 'warning' : 'neutral');
</script>

<template>
    <Head :title="t('landed.intake.title')" />
    <div class="kit-page is-full">
        <PageHeader :title="t('landed.intake.title')" :description="t('landed.intake.description')">
            <template #actions>
                <Link :href="path('shipments.index')" class="type-body text-primary underline-offset-2 hover:underline">{{ t('landed.back') }}</Link>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-4">
            <ListFilters :query="query" />

            <DataTable
                :columns="columns"
                :rows="list.rows"
                row-key="purchase_uuid"
                :mobile-columns="['date', 'invoice', 'landed']"
                v-model:sort="query.sort.value"
                :busy="query.busy.value"
                :title="t('landed.intake.title')"
                :count="list.meta.total"
            >
                <template #cell-date="{ row }">
                    <Link :href="row.href" class="flex flex-col text-start" :data-testid="`intake-row-${row.purchase_uuid}`"><bdi dir="ltr" class="tnum font-semibold text-ink">{{ row.purchase_date }}</bdi></Link>
                </template>
                <template #cell-supplier="{ row }">
                    <span v-if="row.supplier">{{ row.supplier }}</span>
                    <span v-else class="text-ink-3">{{ t('landed.no_supplier') }}</span>
                </template>
                <template #cell-invoice="{ row }">
                    <bdi v-if="row.invoice_number" dir="ltr">{{ row.invoice_number }}</bdi>
                    <span v-else class="text-ink-3">{{ t('landed.intake.no_invoice') }}</span>
                </template>
                <template #cell-status="{ row }"><Badge tone="neutral" size="sm">{{ row.status_label }}</Badge></template>
                <template #cell-lines="{ row }"><Num :value="row.lines_count" :decimals="0" /></template>
                <template #cell-landed="{ row }">
                    <div class="flex flex-col items-start gap-1">
                        <IntakeLandedBadge :state="row.landed_state" />
                        <Link v-if="row.shipment" :href="row.shipment.href" class="text-label text-primary underline-offset-2 hover:underline"><bdi dir="ltr">{{ row.shipment.reference }}</bdi></Link>
                    </div>
                </template>
                <template #cell-coa="{ row }">
                    <div class="flex flex-col items-start gap-1">
                        <Badge :tone="coaTone(row)" size="sm" icon="ph:certificate">{{ t('landed.intake.coa_summary', { done: row.coa_confirmed, total: row.lines_count }) }}</Badge>
                        <span v-if="row.coa_pending > 0" class="text-label text-ink-3">{{ t('landed.intake.coa_pending', { n: row.coa_pending }) }}</span>
                        <span v-if="row.coa_probable > 0" class="text-label text-ink-3" data-testid="intake-probable-count">{{ t('landed.intake.coa_probable', { n: row.coa_probable }) }}</span>
                    </div>
                </template>
                <template #empty>
                    <EmptyState
                        compact
                        :icon="filtered ? 'ph:funnel-x' : 'ph:package'"
                        :title="filtered ? t('filters.filtered_empty_title') : t('landed.intake.empty_title')"
                        :description="filtered ? t('filters.filtered_empty_description') : t('landed.intake.empty_description')"
                    >
                        <template v-if="filtered" #actions>
                            <Button variant="secondary" icon="ph:funnel-x" @click="query.clear()">{{ t('filters.clear_all') }}</Button>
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
