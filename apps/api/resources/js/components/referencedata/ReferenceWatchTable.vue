<script setup>
/**
 * The announcement watch (X-02, X-03): which pages are looked at and when, the changes nobody has read yet, and the log of every look, newest first. A change is only
 * flagged: reading it and marking it as read records who and when, and imports or applies nothing. A look made from a test file says so (synthetic).
 */
import { computed, ref } from 'vue';
import { Alert, Badge, Button, Card, DataTable, EmptyState } from '@kit';
import ConfidenceBadge from '../materials/ConfidenceBadge.vue';
import ReferenceWatchAcknowledgeDrawer from './ReferenceWatchAcknowledgeDrawer.vue';
import { useDateTime } from '../../composables/useDateTime';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    list: { type: Object, required: true },
    query: { type: Object, required: true },
    watch: { type: Object, required: true },
    importCommand: { type: String, required: true },
});

const { t } = useI18n();
const { when } = useDateTime();
const filtered = computed(() => props.query.activeCount.value > 0);
const TONES = { first_seen: 'info', unchanged: 'success', changed: 'warning', unreachable: 'danger', not_configured: 'neutral' };
const ICONS = { first_seen: 'ph:eye', unchanged: 'ph:equals', changed: 'ph:arrows-clockwise', unreachable: 'ph:plugs', not_configured: 'ph:gear' };
const columns = computed(() => [
    { key: 'checked', label: t('reference_data.watch.columns.checked'), sortable: true },
    { key: 'source', label: t('reference_data.watch.columns.source'), sortable: true },
    { key: 'outcome', label: t('reference_data.watch.columns.outcome'), sortable: true },
    { key: 'detail', label: t('reference_data.watch.columns.detail'), hideBelow: 'md' },
    { key: 'review', label: t('reference_data.watch.columns.review') },
]);

const selected = ref(null);
const drawerOpen = ref(false);
function review(row) {
    selected.value = row;
    drawerOpen.value = true;
}

const day = computed(() => t(`reference_data.runs.days.${props.watch.schedule.day}`));

/** The facts of a look as sentences (what was read, or what differs); the page text itself is never shown. */
function lines(row) {
    const detail = row.detail;
    if (!detail) {
        return [];
    }
    const out = [];
    if (detail.kind === 'ifra_amendments') {
        out.push(t('reference_data.watch.amendments', { list: (detail.amendments ?? []).join(', ') || '—', latest: detail.latest ?? '—', documents: detail.documents ?? 0 }));
        if (detail.diff?.added_amendments?.length) {
            out.push(t('reference_data.watch.amendments_added', { list: detail.diff.added_amendments.join(', ') }));
        }
        if (detail.diff?.removed_amendments?.length) {
            out.push(t('reference_data.watch.amendments_removed', { list: detail.diff.removed_amendments.join(', ') }));
        }
    } else if (detail.kind === 'page_text') {
        out.push(detail.diff ? t('reference_data.watch.text_diff', { before: detail.diff.length_before ?? '—', after: detail.diff.length_after ?? '—' }) : t('reference_data.watch.text_length', { length: detail.text_length ?? 0 }));
        if (detail.title) {
            out.push(t('reference_data.watch.title_line', { title: detail.title }));
        }
    }

    return out;
}
</script>

<template>
    <Alert v-if="watch.open_changes > 0" tone="warning" icon="ph:bell-ringing" data-testid="watch-open-alert">{{ t('reference_data.watch.open_changes_alert', { count: watch.open_changes }) }}</Alert>
    <Alert v-else tone="success" icon="ph:check-circle" data-testid="watch-open-alert">{{ t('reference_data.watch.no_open_changes') }}</Alert>

    <Card :title="t('reference_data.watch.sources_title')" :description="`${t('reference_data.watch.schedule_weekly', { day, at: watch.schedule.at })} · ${t('reference_data.watch.schedule_limit', { hours: watch.schedule.max_age_hours })}`" data-testid="watch-sources">
        <ul class="flex flex-col gap-3">
            <li v-for="item in watch.sources" :key="item.source" class="flex flex-col gap-1 border-b border-line pb-3 last:border-0 last:pb-0" :data-testid="`watch-source-${item.source}`">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-semibold" dir="auto">{{ item.label }}</span>
                    <Badge tone="neutral">{{ t('reference_data.watch.task', { task: item.task }) }}</Badge>
                    <ConfidenceBadge v-if="item.confidence" :confidence="item.confidence" />
                    <Badge v-if="item.last_outcome" :tone="TONES[item.last_outcome]" :icon="ICONS[item.last_outcome]">{{ item.last_outcome_label }}</Badge>
                    <Badge v-else tone="neutral">{{ t('reference_data.watch.never') }}</Badge>
                    <Badge v-if="item.last_synthetic" tone="warning" icon="ph:flask">{{ t('reference_data.watch.filters.synthetic') }}</Badge>
                    <Badge v-if="item.open_changes > 0" tone="warning" icon="ph:bell-ringing">{{ t('reference_data.watch.open_badge') }}</Badge>
                </div>
                <p v-if="item.configured" class="text-label text-ink-3"><bdi dir="ltr" class="break-all">{{ item.url }}</bdi><span v-if="item.last_checked_at"> · <bdi dir="ltr" class="tnum">{{ item.last_checked_at }}</bdi></span></p>
                <p v-else class="text-label text-ink-3" dir="auto">{{ t('reference_data.watch.not_configured_source') }}</p>
            </li>
        </ul>
    </Card>

    <DataTable
        :columns="columns"
        :rows="list.rows"
        row-key="id"
        :mobile-columns="['checked', 'source', 'outcome', 'review']"
        v-model:sort="query.sort.value"
        :busy="query.busy.value"
        :title="t('reference_data.watch.title')"
        :count="list.meta.total"
        data-testid="watch-table"
    >
        <template #cell-checked="{ row }"><bdi dir="ltr" class="tnum">{{ row.checked_at }}</bdi></template>
        <template #cell-source="{ row }">
            <span dir="auto">{{ row.source_label }}</span>
            <Badge v-if="row.synthetic" tone="warning" icon="ph:flask" class="ms-2" :title="t('reference_data.watch.synthetic_notice')" data-testid="watch-synthetic">{{ t('reference_data.watch.filters.synthetic') }}</Badge>
        </template>
        <template #cell-outcome="{ row }"><Badge :tone="TONES[row.outcome]" :icon="ICONS[row.outcome]" :data-testid="`watch-outcome-${row.outcome}`">{{ row.outcome_label }}</Badge></template>
        <template #cell-detail="{ row }">
            <span v-if="row.error" class="text-danger-ink" dir="auto">{{ row.error }}</span>
            <ul v-else class="text-ink-2"><li v-for="line in lines(row)" :key="line" dir="auto">{{ line }}</li></ul>
        </template>
        <template #cell-review="{ row }">
            <Button v-if="row.open" size="sm" variant="secondary" icon="ph:check" :data-testid="`watch-review-${row.id}`" @click="review(row)">{{ t('reference_data.watch.acknowledge') }}</Button>
            <span v-else-if="row.acknowledgement" class="text-label text-ink-2" dir="auto" data-testid="watch-reviewed">{{ row.acknowledgement.by ? t('reference_data.watch.reviewed_by', { by: row.acknowledgement.by, at: when(row.acknowledgement.at) }) : t('reference_data.watch.reviewed_by_unknown', { at: when(row.acknowledgement.at) }) }}</span>
            <span v-else class="text-ink-3">—</span>
        </template>
        <template #empty>
            <EmptyState compact :icon="filtered ? 'ph:funnel-x' : 'ph:binoculars'" :title="filtered ? t('filters.filtered_empty_title') : t('reference_data.watch.empty_title')" :description="filtered ? t('filters.filtered_empty_description') : t('reference_data.watch.empty_description', { command: importCommand })" />
        </template>
    </DataTable>

    <ReferenceWatchAcknowledgeDrawer v-model:open="drawerOpen" :row="selected" :lines="selected ? lines(selected) : []" />
</template>
