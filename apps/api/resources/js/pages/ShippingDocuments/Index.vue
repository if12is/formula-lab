<script setup>
/**
 * The supplier invoices and bills of lading the model has read (P-12): number, supplier, state (waiting for a person, confirmed, rejected) and how
 * many materials it proposed. Search, filters, sort and page live in the URL like every list. A row opens its review screen; "Read a shipping
 * document" uploads a new one. Nothing here is a shipment: a shipment exists only after a person confirms a reading.
 */
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import { Badge, Button, DataTable, EmptyState, PageHeader, Pagination } from '@kit';
import ShippingStatusBadge from '../../components/shipping/ShippingStatusBadge.vue';
import ShippingUploadModal from '../../components/shipping/ShippingUploadModal.vue';
import ListFilters from '../../components/list/ListFilters.vue';
import { useDateTime } from '../../composables/useDateTime';
import { useI18n } from '../../composables/useI18n';
import { useListQuery } from '../../composables/useListQuery';
import { path } from '../../lib/routes';

const props = defineProps({
    list: { type: Object, required: true },
    upload: { type: Object, required: true },
});

const { t } = useI18n();
const { when } = useDateTime();
const query = useListQuery(props.list.schema);
const uploading = ref(false);

const columns = computed(() => [
    { key: 'when', label: t('ship_docs.columns.when'), sortable: true },
    { key: 'reference', label: t('ship_docs.columns.reference'), sortable: true },
    { key: 'supplier', label: t('ship_docs.columns.supplier'), sortable: true, hideBelow: 'md' },
    { key: 'kind', label: t('ship_docs.columns.kind'), hideBelow: 'lg' },
    { key: 'status', label: t('ship_docs.columns.status'), sortable: true },
    { key: 'lines', label: t('ship_docs.columns.lines'), sortable: true, align: 'end', hideBelow: 'md' },
    { key: 'file', label: t('ship_docs.columns.file'), hideBelow: 'lg' },
]);

const filtered = computed(() => query.activeCount.value > 0);
</script>

<template>
    <Head :title="t('ship_docs.title')" />
    <div class="kit-page is-full" data-testid="ship-docs-list">
        <PageHeader :title="t('ship_docs.title')" :description="t('ship_docs.description')">
            <template #actions>
                <Button variant="secondary" icon="ph:truck" :href="path('shipments.index')">{{ t('landed.title') }}</Button>
                <Button icon="ph:upload-simple" data-testid="ship-docs-upload-open" @click="uploading = true">{{ t('ship_docs.upload.open') }}</Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-4">
            <ListFilters :query="query" />

            <DataTable
                :columns="columns"
                :rows="list.rows"
                row-key="id"
                :row-href="(row) => row.href"
                :mobile-columns="['when', 'reference', 'status']"
                v-model:sort="query.sort.value"
                :busy="query.busy.value"
                :title="t('ship_docs.title')"
                :count="list.meta.total"
            >
                <template #cell-when="{ row }"><bdi class="tnum">{{ when(row.created_at) }}</bdi></template>
                <template #cell-reference="{ row }">
                    <bdi v-if="row.reference" dir="ltr" class="font-mono font-semibold text-ink">{{ row.reference }}</bdi>
                    <span v-else class="text-ink-3" :title="t('ship_docs.no_reference_hint')">{{ t('ship_docs.no_reference') }}</span>
                </template>
                <template #cell-supplier="{ row }"><span>{{ row.supplier ?? t('common.no_data') }}</span></template>
                <template #cell-kind="{ row }"><span class="text-label text-ink-2">{{ t(`ship_docs.enums.kind.${row.kind}`) }}</span></template>
                <template #cell-status="{ row }">
                    <span class="flex flex-wrap items-center gap-2">
                        <ShippingStatusBadge :status="row.status" />
                        <Badge v-if="row.missing_count > 0 && row.status === 'extracted'" tone="warning">{{ t('ship_docs.missing_short', { count: row.missing_count }) }}</Badge>
                        <Badge v-if="row.text_check === 'unverified'" tone="info" :title="t('ship_docs.review.unverified')">{{ t('ship_docs.unverified_short') }}</Badge>
                    </span>
                </template>
                <template #cell-lines="{ row }"><bdi class="tnum">{{ row.line_count }}</bdi></template>
                <template #cell-file="{ row }"><bdi dir="ltr" class="text-label text-ink-2">{{ row.file_name }}</bdi></template>
                <template #empty>
                    <EmptyState
                        compact
                        :icon="filtered ? 'ph:funnel-x' : 'ph:file-magnifying-glass'"
                        :title="filtered ? t('filters.filtered_empty_title') : t('ship_docs.empty_title')"
                        :description="filtered ? t('filters.filtered_empty_description') : t('ship_docs.empty_description')"
                    >
                        <template #actions>
                            <Button v-if="filtered" variant="secondary" icon="ph:funnel-x" @click="query.clear()">{{ t('filters.clear_all') }}</Button>
                            <Button v-else icon="ph:upload-simple" @click="uploading = true">{{ t('ship_docs.upload.open') }}</Button>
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

        <ShippingUploadModal v-model:open="uploading" :upload="upload" />
    </div>
</template>
