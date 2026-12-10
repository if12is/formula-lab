<script setup>
/**
 * The home screen: how much is on this device, what is waiting to be sent, what conflicts, the license, and the four file actions
 * (pull a snapshot, save the pending changes, load the server's answer, install a license). Each action is a user click that opens a file dialog.
 */
import { computed, onMounted, ref } from 'vue';
import { Alert, Badge, Button, Card, DescriptionList, EmptyState, PageHeader, StatCard, Tag, toast } from '@kit';
import SyncCard from '../components/SyncCard.vue';
import { useApi } from '../composables/useApi';
import { useAppEvent } from '../composables/useAppEvent';
import { useT } from '../composables/useT';

const { t } = useT();
const { call } = useApi();
const status = ref(null);

const refresh = async () => { status.value = await call('status'); };
onMounted(refresh);
useAppEvent('syncChanged', refresh);

const license = computed(() => status.value?.license ?? null);
const licenseTone = computed(() => (license.value?.status === 'valid' ? 'success' : 'warning'));

async function pull() {
    const report = await call('pullFromFile');
    if (report) {
        toast.success(t('overview.sync.pull_done', report));
    }
    await refresh();
}

async function exportBatch() {
    const result = await call('exportPushBatch');
    toast[result ? 'success' : 'info'](result ? t('overview.sync.export_done', result) : t('overview.sync.export_nothing'));
}

async function importResults() {
    const report = await call('importPushResults');
    if (report) {
        toast.success(t('overview.sync.import_done', report));
    }
    await refresh();
}

async function installLicense() {
    await call('installLicense');
    await refresh();
}
</script>

<template>
    <div class="kit-page">
        <PageHeader :title="t('overview.title')" :description="t('overview.description')" />

        <div v-if="status" class="flex flex-col gap-6">
            <Alert tone="info" icon="ph:wifi-slash">{{ t('app.offline_note') }}</Alert>

            <div class="grid grid-cols-2 gap-4 lg:grid-cols-5">
                <StatCard :label="t('overview.stat.formulas')" :value="status.counts.formulas" data-testid="stat-formulas" />
                <StatCard :label="t('overview.stat.materials')" :value="status.counts.trade_materials" data-testid="stat-materials" />
                <StatCard :label="t('overview.stat.prices')" :value="status.counts.prices" data-testid="stat-prices" />
                <StatCard :label="t('overview.stat.pending')" :value="status.pendingChanges" data-testid="stat-pending" />
                <StatCard :label="t('overview.stat.conflicts')" :value="status.openConflicts" :alert="status.openConflicts > 0" data-testid="stat-conflicts" />
            </div>

            <SyncCard @synced="refresh" />

            <Card :title="t('overview.sync.title')">
                <EmptyState v-if="!status.hasSnapshot" icon="ph:cloud-slash" :title="t('overview.sync.none_title')" :description="t('overview.sync.none_description')" />
                <DescriptionList
                    v-else
                    :items="[
                        { term: t('overview.sync.last'), value: status.pulledAt, mono: true },
                        { term: t('overview.sync.snapshot'), value: status.snapshotId.slice(0, 16), mono: true },
                        { term: t('overview.sync.dataset'), value: status.datasetVersion, mono: true },
                        { term: t('overview.sync.device'), value: status.deviceId, mono: true },
                    ]"
                />
                <template #footer>
                    <div class="flex flex-wrap gap-2">
                        <Button icon="ph:download-simple" data-testid="pull" @click="pull">{{ t('overview.sync.pull') }}</Button>
                        <Button variant="secondary" icon="ph:upload-simple" data-testid="export" @click="exportBatch">{{ t('overview.sync.export') }}</Button>
                        <Button variant="secondary" icon="ph:file-arrow-down" data-testid="import" @click="importResults">{{ t('overview.sync.import') }}</Button>
                    </div>
                </template>
            </Card>

            <Card :title="t('overview.license.title')" :description="t('overview.license.note')">
                <div class="flex flex-col gap-3">
                    <Badge :tone="licenseTone" dot data-testid="license-status">{{ t(`license.status.${license.status}`) }}</Badge>
                    <DescriptionList
                        v-if="license.license"
                        :items="[
                            { term: t('overview.license.plan'), value: license.license.plan },
                            { term: t('overview.license.tenant'), value: license.license.tenant },
                            { term: t('overview.license.expires'), value: license.license.expires_at, mono: true },
                        ]"
                    />
                    <div v-if="license.license" class="flex flex-wrap gap-1">
                        <Tag v-for="feature in license.license.features" :key="feature">{{ feature }}</Tag>
                    </div>
                </div>
                <template #footer>
                    <Button variant="secondary" icon="ph:key" data-testid="install-license" @click="installLicense">{{ t('overview.license.install') }}</Button>
                </template>
            </Card>
        </div>
    </div>
</template>
