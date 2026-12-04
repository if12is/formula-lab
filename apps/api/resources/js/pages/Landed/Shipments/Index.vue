<script setup>
/**
 * The shipments of the landed-cost overlay (G-07): Formula Lab's own record of what was bought, what it cost to bring it in, and the
 * delivered cost that follows. Filtered, sorted and paged through ListFilters / useListQuery (state in the URL). A row opens the shipment editor.
 */
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { Badge, Button, DataTable, EmptyState, PageHeader, Pagination } from '@kit';
import ListFilters from '../../../components/list/ListFilters.vue';
import ShipmentFormModal from '../../../components/landed/ShipmentFormModal.vue';
import Num from '../../../components/Num.vue';
import { useI18n } from '../../../composables/useI18n';
import { useListQuery } from '../../../composables/useListQuery';
import { path } from '../../../lib/routes';

const props = defineProps({
    list: { type: Object, required: true },
    currencyOptions: { type: Array, required: true },
    vatOptions: { type: Array, required: true },
    confidenceOptions: { type: Array, required: true },
    sourceKindOptions: { type: Array, required: true },
    formUrls: { type: Object, required: true },
    prefill: { type: Object, default: null },
});

const { t } = useI18n();
const query = useListQuery(props.list.schema);
const formOpen = ref(props.prefill !== null);

const columns = computed(() => [
    { key: 'reference', label: t('landed.columns.reference'), sortable: true },
    { key: 'supplier_name', label: t('landed.columns.supplier'), sortable: true, hideBelow: 'md' },
    { key: 'shipment_date', label: t('landed.columns.shipment_date'), sortable: true },
    { key: 'currency', label: t('landed.columns.currency'), sortable: true, hideBelow: 'lg' },
    { key: 'lines_count', label: t('landed.columns.lines_count'), sortable: true },
    { key: 'charges_count', label: t('landed.columns.charges_count'), sortable: true, hideBelow: 'lg' },
    { key: 'vat_mode', label: t('landed.columns.vat'), hideBelow: 'xl' },
]);

const filtered = computed(() => query.activeCount.value > 0);
</script>

<template>
    <Head :title="t('landed.title')" />
    <div class="kit-page is-full">
        <PageHeader :title="t('landed.title')" :description="t('landed.description')">
            <template #actions>
                <Link :href="path('shipments.intake.index')" class="type-body text-primary underline-offset-2 hover:underline" data-testid="intake-link">{{ t('landed.intake.title') }}</Link>
                <Link :href="path('shipping-documents.index')" class="type-body text-primary underline-offset-2 hover:underline" data-testid="ship-docs-link">{{ t('ship_docs.title') }}</Link>
                <Link :href="path('settings.exchange-rates.index')" class="type-body text-primary underline-offset-2 hover:underline">{{ t('nav.exchange_rates') }}</Link>
                <Button icon="ph:plus" data-testid="shipment-new" @click="formOpen = true">{{ t('landed.new') }}</Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-4">
            <ListFilters :query="query" />

            <DataTable
                :columns="columns"
                :rows="list.rows"
                row-key="id"
                :mobile-columns="['reference', 'shipment_date', 'lines_count']"
                v-model:sort="query.sort.value"
                :busy="query.busy.value"
                :title="t('landed.title')"
                :count="list.meta.total"
            >
                <template #cell-reference="{ row }">
                    <Link :href="path('shipments.show', row.id)" class="flex flex-col text-start" :data-testid="`shipment-row-${row.id}`">
                        <bdi dir="ltr" class="font-semibold text-ink">{{ row.reference }}</bdi>
                        <Badge v-if="row.has_sanad_link" tone="info" size="sm" icon="ph:link-simple" class="self-start">{{ t('landed.sanad_linked') }}</Badge>
                    </Link>
                </template>
                <template #cell-supplier_name="{ row }">
                    <span v-if="row.supplier_name">{{ row.supplier_name }}</span>
                    <span v-else class="text-ink-3">{{ t('landed.no_supplier') }}</span>
                </template>
                <template #cell-shipment_date="{ row }"><bdi dir="ltr" class="tnum">{{ row.shipment_date }}</bdi></template>
                <template #cell-currency="{ row }"><bdi dir="ltr">{{ row.currency }}</bdi></template>
                <template #cell-lines_count="{ row }"><Num :value="row.lines_count" :decimals="0" /></template>
                <template #cell-charges_count="{ row }"><Num :value="row.charges_count" :decimals="0" /></template>
                <template #cell-vat_mode="{ row }">
                    <Badge :tone="row.vat_mode ? 'neutral' : 'warning'" size="sm">{{ row.vat_mode ? t(`enums.tax_mode.${row.vat_mode}`) : t('landed.vat_not_chosen') }}</Badge>
                </template>
                <template #empty>
                    <EmptyState
                        compact
                        :icon="filtered ? 'ph:funnel-x' : 'ph:truck'"
                        :title="filtered ? t('filters.filtered_empty_title') : t('landed.empty_title')"
                        :description="filtered ? t('filters.filtered_empty_description') : t('landed.empty_description')"
                    >
                        <template #actions>
                            <Button v-if="filtered" variant="secondary" icon="ph:funnel-x" @click="query.clear()">{{ t('filters.clear_all') }}</Button>
                            <Button v-else icon="ph:plus" @click="formOpen = true">{{ t('landed.new') }}</Button>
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

        <ShipmentFormModal
            v-model:open="formOpen"
            :shipment="null"
            :prefill="prefill"
            :currency-options="currencyOptions"
            :vat-options="vatOptions"
            :confidence-options="confidenceOptions"
            :source-kind-options="sourceKindOptions"
            :urls="formUrls"
        />
    </div>
</template>
