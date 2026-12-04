<script setup>
/**
 * The "Updates" panel (V-06): current version, channel, last check, the available release, and the three actions (check, download + verify,
 * install on restart). The network switch is the user's permission for the network (off at every launch); nothing is fetched without it.
 * "Install on restart" stays disabled with its reason when this build has no real installer.
 */
import { computed, onMounted, ref } from 'vue';
import { Alert, Badge, Button, Card, Checkbox, DescriptionList, PageHeader, Switch, toast } from '@kit';
import { useApi } from '../composables/useApi';
import { useT } from '../composables/useT';

const { t } = useT();
const { call } = useApi();
const status = ref(null);
const busy = ref(false);
const acknowledged = ref(false);

const refresh = async () => { status.value = await call('updateStatus'); };
onMounted(refresh);

/** Runs an update call; the failure already toasted by useApi, so only the status needs refreshing afterwards. */
async function run(channel, ...args) {
    busy.value = true;
    try {
        status.value = await call(channel, ...args);
        return true;
    } catch {
        await refresh();
        return false;
    } finally {
        busy.value = false;
    }
}

const setNetwork = async (allowed) => { status.value = await call('updateSetNetwork', allowed); };
const check = () => run('updateCheck');
const stage = async () => { if (await run('updateStage')) { toast.success(t('updates.staged_done')); } };
const install = async () => { if (await run('updateInstall', acknowledged.value)) { toast.success(t('updates.install_scheduled')); } };

const canUse = computed(() => status.value?.enabled && status.value?.feedConfigured);
const phaseTone = computed(() => ({ available: 'warning', staged: 'info', install_scheduled: 'success', up_to_date: 'success' })[status.value?.phase] ?? 'neutral');
</script>

<template>
    <div class="kit-page">
        <PageHeader :title="t('updates.title')" :description="t('updates.description')" />

        <div v-if="status" class="flex flex-col gap-6" data-testid="updates-panel">
            <Alert v-if="!status.enabled" tone="info" icon="ph:power" data-testid="updates-disabled">{{ t('updates.disabled') }}</Alert>
            <Alert v-else-if="!status.feedConfigured" tone="warning" data-testid="updates-no-feed">{{ t('updates.no_feed') }}</Alert>
            <Alert v-if="status.lastError" tone="danger" data-testid="updates-error">{{ t(`errors.${status.lastError}`) }}</Alert>

            <Card :title="t('updates.status_title')">
                <div class="flex flex-col gap-4">
                    <Badge :tone="phaseTone" dot data-testid="updates-phase">{{ t(`updates.phase.${status.phase}`) }}</Badge>
                    <DescriptionList
                        :items="[
                            { term: t('updates.current'), value: status.currentVersion, mono: true },
                            { term: t('updates.channel'), value: t(`updates.channel.${status.channel}`) },
                            { term: t('updates.last_check'), value: status.lastCheckAt ?? t('updates.never'), mono: true },
                            { term: t('updates.available'), value: status.available ? status.available.version : t('common.none'), mono: true },
                        ]"
                    />
                    <Alert v-if="status.available?.belowMinSupported" tone="warning" data-testid="updates-min-supported">{{ t('updates.below_min_supported') }}</Alert>
                    <Alert v-if="status.available?.mirrorSchemaChange" tone="info" data-testid="updates-backup-note">{{ t('updates.backup_note') }}</Alert>
                    <Alert v-if="status.backupPath" tone="success" data-testid="updates-backup">{{ t('updates.backup_done', { path: status.backupPath }) }}</Alert>
                </div>
            </Card>

            <Card :title="t('updates.actions_title')">
                <div class="flex flex-col gap-4">
                    <Switch :model-value="status.networkAllowed" :label="t('updates.network')" :description="t('updates.network_hint')" @update:model-value="setNetwork" />
                    <Alert v-if="status.pendingOutbox > 0 && status.phase === 'staged'" tone="warning" data-testid="updates-outbox-warning">
                        {{ t('updates.outbox_warning', { count: status.pendingOutbox }) }}
                        <Checkbox v-model="acknowledged" :label="t('updates.outbox_ack')" />
                    </Alert>
                    <Alert v-if="status.phase === 'staged' && !status.installerAvailable" tone="info" data-testid="updates-no-installer">{{ t('updates.no_installer') }}</Alert>
                </div>
                <template #footer>
                    <div class="flex flex-wrap gap-2">
                        <Button icon="ph:arrows-clockwise" :disabled="busy || !canUse || !status.networkAllowed" data-testid="updates-check" @click="check">{{ t('updates.check') }}</Button>
                        <Button variant="secondary" icon="ph:download-simple" :disabled="busy || status.phase !== 'available' || !status.networkAllowed" data-testid="updates-stage" @click="stage">{{ t('updates.stage') }}</Button>
                        <Button variant="secondary" icon="ph:power" :disabled="busy || status.phase !== 'staged' || !status.installerAvailable || (status.pendingOutbox > 0 && !acknowledged)" data-testid="updates-install" @click="install">{{ t('updates.install') }}</Button>
                    </div>
                </template>
            </Card>
        </div>
    </div>
</template>
