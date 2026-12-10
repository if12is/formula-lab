<script setup>
/**
 * Server sync (V-07): the network permission, whether a server and an automatic interval are set, the last result and its error, the "sync now"
 * button, and a way to the conflicts it found (which are never resolved automatically). The file-based sync stays on the home page as the offline path.
 */
import { onMounted, ref } from 'vue';
import { Alert, Button, Card, DescriptionList, toast } from '@kit';
import NetworkSwitch from './NetworkSwitch.vue';
import { useApi } from '../composables/useApi';
import { useAppEvent } from '../composables/useAppEvent';
import { useT } from '../composables/useT';

const emit = defineEmits(['synced']);
const { t } = useT();
const { call } = useApi();
const status = ref(null);
const busy = ref(false);

const refresh = async () => { status.value = await call('syncStatus'); };
onMounted(refresh);
useAppEvent('syncChanged', refresh);

async function syncNow() {
    busy.value = true;
    try {
        status.value = await call('syncNow');
        const { conflicts } = status.value.last.pulled;
        const pushed = status.value.last.pushed;
        toast[pushed.conflicts + conflicts > 0 ? 'warning' : 'success'](pushed.conflicts + conflicts > 0 ? t('sync.done_conflicts', { count: status.value.openConflicts }) : t('sync.done'));
        emit('synced');
    } catch {
        await refresh();
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Card v-if="status" :title="t('sync.title')" :description="t('sync.description')" data-testid="sync-card">
        <div class="flex flex-col gap-4">
            <Alert v-if="!status.configured" tone="info" icon="ph:plugs" data-testid="sync-not-configured">{{ t('sync.not_configured') }}</Alert>
            <Alert v-if="status.lastError" tone="danger" data-testid="sync-error">{{ t(`errors.${status.lastError}`) }}</Alert>
            <Alert v-if="status.openConflicts > 0" tone="warning" icon="ph:git-merge" data-testid="sync-conflicts">
                {{ t('sync.conflicts', { count: status.openConflicts }) }}
                <Button variant="secondary" href="/conflicts" data-testid="sync-open-conflicts">{{ t('sync.open_conflicts') }}</Button>
            </Alert>
            <NetworkSwitch :allowed="status.networkAllowed" @changed="refresh" />
            <DescriptionList
                :items="[
                    { term: t('sync.mode'), value: status.autoActive ? t('sync.mode_auto', { seconds: status.autoIntervalSeconds }) : t('sync.mode_manual') },
                    { term: t('sync.last_run'), value: status.lastRunAt ?? t('sync.never'), mono: true },
                    { term: t('sync.last_result'), value: status.last ? t('sync.result', { applied: status.last.pushed.applied, rejected: status.last.pushed.rejected, changes: status.last.pulled.inserted + status.last.pulled.updated + status.last.pulled.deleted }) : t('common.none') },
                    { term: t('sync.pending'), value: status.pendingChanges },
                ]"
            />
        </div>
        <template #footer>
            <Button icon="ph:arrows-clockwise" :disabled="busy || !status.configured || !status.networkAllowed" :loading="busy" data-testid="sync-now" @click="syncNow">{{ t('sync.now') }}</Button>
        </template>
    </Card>
</template>
