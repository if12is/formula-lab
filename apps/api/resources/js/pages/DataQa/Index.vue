<script setup>
/**
 * The data cleaning review (P-06): the conflicts the engine found between stored, sourced values. The engine only proposes; each finding opens in
 * a drawer where a person accepts (the proposed change is applied through the material services) or rejects it, with a reason recorded with who and
 * when. Search, filters, sort and page live in the URL like every list.
 */
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { Alert, Button, DataTable, EmptyState, PageHeader, Pagination } from '@kit';
import DataQaFindingPanel from '../../components/dataqa/DataQaFindingPanel.vue';
import ListFilters from '../../components/list/ListFilters.vue';
import StatusBadge from '../../components/StatusBadge.vue';
import { useDateTime } from '../../composables/useDateTime';
import { useI18n } from '../../composables/useI18n';
import { useListQuery } from '../../composables/useListQuery';

const props = defineProps({
    list: { type: Object, required: true },
    urls: { type: Object, required: true },
    slipCheckActive: { type: Boolean, required: true },
});

const { t } = useI18n();
const { when } = useDateTime();
const query = useListQuery(props.list.schema);
const scanning = ref(false);
const openId = ref(null);
const panelOpen = ref(false);

// The drawer reads the row by id from the current page, so it follows a reload (a decision turns the row into its decided form).
const selected = computed(() => props.list.rows.find((row) => row.id === openId.value) ?? null);
const filtered = computed(() => query.activeCount.value > 0);

const columns = computed(() => [
    { key: 'severity', label: t('data_qa.columns.severity'), sortable: true },
    { key: 'material', label: t('data_qa.columns.material'), sortable: true },
    { key: 'check', label: t('data_qa.columns.check'), sortable: true, hideBelow: 'md' },
    { key: 'status', label: t('data_qa.columns.status'), sortable: true },
    { key: 'seen', label: t('data_qa.columns.seen'), sortable: true, hideBelow: 'lg' },
]);

function open(row) {
    openId.value = row.id;
    panelOpen.value = true;
}

function scan() {
    router.post(props.urls.scan, {}, {
        preserveScroll: true,
        onStart: () => { scanning.value = true; },
        onFinish: () => { scanning.value = false; },
    });
}

const decideUrls = (row) => ({ accept: `/data-qa/${row.id}/accept`, reject: `/data-qa/${row.id}/reject` });
</script>

<template>
    <Head :title="t('data_qa.title')" />
    <div class="kit-page is-full" data-testid="data-qa-list">
        <PageHeader :title="t('data_qa.title')" :description="t('data_qa.description')">
            <template #actions>
                <Button icon="ph:magnifying-glass" :loading="scanning" data-testid="data-qa-scan" @click="scan">{{ scanning ? t('data_qa.scan.running') : t('data_qa.scan.open') }}</Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-4">
            <Alert v-if="!slipCheckActive" tone="info" icon="ph:info" data-testid="data-qa-slip-notice">{{ t('data_qa.slip_notice') }}</Alert>

            <ListFilters :query="query" />

            <DataTable
                :columns="columns"
                :rows="list.rows"
                row-key="id"
                :mobile-columns="['severity', 'material', 'status']"
                v-model:sort="query.sort.value"
                :busy="query.busy.value"
                :title="t('data_qa.title')"
                :count="list.meta.total"
                @row-click="open"
            >
                <template #cell-severity="{ row }"><StatusBadge kind="data_qa_severity" :status="row.severity" /></template>
                <template #cell-material="{ row }">
                    <button type="button" class="flex flex-col items-start text-start" :data-testid="`data-qa-row-${row.id}`" @click="open(row)">
                        <span class="font-semibold text-ink">{{ row.material_name }}</span>
                        <span class="type-caption text-ink-3">{{ row.property_label ?? '—' }}</span>
                    </button>
                </template>
                <template #cell-check="{ row }"><span class="text-ink-2">{{ t(`enums.data_qa_check.${row.check}`) }}</span></template>
                <template #cell-status="{ row }"><StatusBadge kind="data_qa_finding_status" :status="row.status" /></template>
                <template #cell-seen="{ row }"><bdi class="tnum">{{ when(row.last_seen_at) }}</bdi></template>
                <template #empty>
                    <EmptyState
                        compact
                        :icon="filtered ? 'ph:funnel-x' : 'ph:broom'"
                        :title="filtered ? t('filters.filtered_empty_title') : t('data_qa.empty_title')"
                        :description="filtered ? t('filters.filtered_empty_description') : t('data_qa.empty_description')"
                    >
                        <template #actions>
                            <Button v-if="filtered" variant="secondary" icon="ph:funnel-x" @click="query.clear()">{{ t('filters.clear_all') }}</Button>
                            <Button v-else icon="ph:magnifying-glass" @click="scan">{{ t('data_qa.scan.open') }}</Button>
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

        <DataQaFindingPanel v-model:open="panelOpen" :finding="selected" :decide-urls="decideUrls" />
    </div>
</template>
