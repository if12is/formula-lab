<script setup>
/** The browser sessions of the signed-in account (U-08): device, address, last activity; end one or all the others. The current session is marked and cannot be ended here. */
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { Badge, Button, Card, DataTable, EmptyState, IconButton } from '@kit';
import { useDateTime } from '../../composables/useDateTime';
import { useI18n } from '../../composables/useI18n';
import { path } from '../../lib/routes';

const props = defineProps({
    sessions: { type: Array, required: true },
    urls: { type: Object, required: true },
});

const { t } = useI18n();
const { when } = useDateTime();

const columns = computed(() => [
    { key: 'device', label: t('account.sessions.columns.device') },
    { key: 'ip', label: t('account.sessions.columns.ip'), hideBelow: 'sm' },
    { key: 'last_active_at', label: t('account.sessions.columns.last_active') },
    { key: 'actions', label: t('account.sessions.columns.actions'), align: 'end' },
]);

const others = computed(() => props.sessions.filter((session) => !session.current).length);

function device(row) {
    return row.browser || row.system
        ? t('account.sessions.device_format', { browser: row.browser ?? '—', system: row.system ?? '—' })
        : t('account.sessions.unknown_device');
}

function revoke(row) {
    router.delete(path('account.sessions.revoke', row.id), { preserveScroll: true });
}

function revokeOthers() {
    router.delete(props.urls.revokeOthers, { preserveScroll: true });
}
</script>

<template>
    <Card :title="t('account.sessions.title')" :description="t('account.sessions.description')" data-testid="sessions-card">
        <template #actions>
            <Button variant="secondary" size="sm" icon="ph:sign-out" :disabled="others === 0" data-testid="revoke-others" @click="revokeOthers">{{ t('account.sessions.revoke_others') }}</Button>
        </template>

        <DataTable :columns="columns" :rows="sessions" row-key="id" :mobile-columns="['device', 'last_active_at', 'actions']" :title="t('account.sessions.title')" :count="sessions.length">
            <template #cell-device="{ row }">
                <span class="flex flex-wrap items-center gap-2" :data-session-current="row.current ? 'true' : 'false'">
                    <span class="font-semibold text-ink">{{ device(row) }}</span>
                    <Badge v-if="row.current" tone="info" size="sm" data-testid="session-current">{{ t('account.sessions.current') }}</Badge>
                </span>
            </template>
            <template #cell-ip="{ row }"><bdi dir="ltr" class="tnum">{{ row.ip ?? '—' }}</bdi></template>
            <template #cell-last_active_at="{ row }"><bdi class="tnum">{{ when(row.last_active_at) }}</bdi></template>
            <template #cell-actions="{ row }">
                <IconButton v-if="!row.current" icon="ph:x-circle" variant="ghost" size="sm" :label="t('account.sessions.revoke')" data-testid="revoke-session" @click="revoke(row)" />
            </template>
            <template #empty>
                <EmptyState compact icon="ph:devices" :title="t('account.sessions.empty')" />
            </template>
        </DataTable>
        <p class="mt-3 text-label text-ink-3">{{ others === 0 ? t('account.sessions.none_other') : t('account.sessions.revoke_others_hint') }}</p>
    </Card>
</template>
