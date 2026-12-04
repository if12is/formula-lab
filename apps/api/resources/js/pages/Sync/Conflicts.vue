<script setup>
/**
 * Desktop sync conflicts (V-07): a change a desktop sent that the server could not apply because the record moved. Nothing is resolved by the
 * system; each row opens in a drawer with both sides next to each other, where a person keeps the server's version, keeps the device's, or writes
 * the values by hand, with a required reason. Search, filters, sort and page live in the URL like every list.
 */
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { Button, DataTable, EmptyState, PageHeader, Pagination, StatCard } from '@kit';
import SyncConflictPanel from '../../components/sync/SyncConflictPanel.vue';
import ListFilters from '../../components/list/ListFilters.vue';
import StatusBadge from '../../components/StatusBadge.vue';
import { useDateTime } from '../../composables/useDateTime';
import { useI18n } from '../../composables/useI18n';
import { useListQuery } from '../../composables/useListQuery';

const props = defineProps({
    list: { type: Object, required: true },
    status: { type: Object, required: true },
    resolutions: { type: Array, required: true },
});

const { t } = useI18n();
const { when } = useDateTime();
const query = useListQuery(props.list.schema);
const openId = ref(null);
const panelOpen = ref(false);

// The drawer reads the row by id from the current page, so it follows a reload (a decision turns the row into its decided form).
const selected = computed(() => props.list.rows.find((row) => row.id === openId.value) ?? null);
const filtered = computed(() => query.activeCount.value > 0);

const columns = computed(() => [
    { key: 'reason', label: t('sync.columns.reason'), sortable: true },
    { key: 'subject', label: t('sync.columns.subject') },
    { key: 'table', label: t('sync.columns.table'), sortable: true, hideBelow: 'md' },
    { key: 'device', label: t('sync.columns.device'), sortable: true, hideBelow: 'lg' },
    { key: 'state', label: t('sync.columns.state'), sortable: true },
    { key: 'detected', label: t('sync.columns.detected'), sortable: true, hideBelow: 'lg' },
]);

const refreshing = ref(false);

function refresh() {
    router.reload({ only: ['list', 'status'], onStart: () => { refreshing.value = true; }, onFinish: () => { refreshing.value = false; } });
}

function open(row) {
    openId.value = row.id;
    panelOpen.value = true;
}
</script>

<template>
    <Head :title="t('sync.title')" />
    <div class="kit-page is-full" data-testid="sync-conflicts">
        <PageHeader :title="t('sync.title')" :description="t('sync.description')">
            <template #actions>
                <Button variant="secondary" icon="ph:arrows-clockwise" :loading="refreshing" data-testid="sync-refresh" @click="refresh">{{ t('sync.refresh') }}</Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-4">
            <div class="grid grid-cols-2 gap-3 md:grid-cols-4" data-testid="sync-status">
                <StatCard :label="t('sync.status.open')" :value="String(status.open_conflicts)" />
                <StatCard :label="t('sync.status.resolved')" :value="String(status.resolved_conflicts)" />
                <StatCard :label="t('sync.status.head')" :value="String(status.head_seq)" />
                <StatCard :label="t('sync.status.devices')" :value="String(status.devices.length)" />
            </div>

            <ListFilters :query="query" />

            <DataTable
                :columns="columns"
                :rows="list.rows"
                row-key="id"
                :mobile-columns="['reason', 'subject', 'state']"
                v-model:sort="query.sort.value"
                :busy="query.busy.value"
                :title="t('sync.title')"
                :count="list.meta.total"
                @row-click="open"
            >
                <template #cell-reason="{ row }">
                    <button type="button" class="text-start font-semibold text-ink" :data-testid="`sync-row-${row.id}`" @click="open(row)">{{ t(`enums.sync_conflict_reason.${row.reason}`) }}</button>
                </template>
                <template #cell-subject="{ row }"><bdi dir="auto" class="text-ink-2">{{ row.subject }}</bdi></template>
                <template #cell-table="{ row }"><span class="text-ink-2">{{ t(`sync.tables.${row.table}`) }}</span></template>
                <template #cell-device="{ row }"><bdi class="tnum text-ink-2">{{ row.device_id }}</bdi></template>
                <template #cell-state="{ row }"><StatusBadge kind="sync_conflict_state" :status="row.state" /></template>
                <template #cell-detected="{ row }"><bdi class="tnum">{{ when(row.detected_at) }}</bdi></template>
                <template #empty>
                    <EmptyState
                        compact
                        :icon="filtered ? 'ph:funnel-x' : 'ph:arrows-clockwise'"
                        :title="filtered ? t('filters.filtered_empty_title') : t('sync.empty_title')"
                        :description="filtered ? t('filters.filtered_empty_description') : t('sync.empty_description')"
                    />
                </template>
            </DataTable>

            <Pagination
                v-model:page="query.page.value"
                v-model:per-page="query.per.value"
                :total="list.meta.total"
                :per-page-options="list.schema.perPageOptions"
            />
        </div>

        <SyncConflictPanel v-model:open="panelOpen" :conflict="selected" :resolutions="resolutions" />
    </div>
</template>
