<script setup>
/**
 * System health (V-04): the readiness checks (database, queue, storage, last backup, last Sanad sync), the newest result of the scheduled
 * self-check, and the two probe URLs for an external uptime monitor. Read-only; the report carries operational facts only, never a formula or a cost.
 */
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { Alert, Badge, Button, Card, CopyButton, DataTable, PageHeader } from '@kit';
import { useDateTime } from '../../composables/useDateTime';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    report: { type: Object, required: true },
    lastSelfCheck: { type: Object, default: null },
    criticalKeys: { type: Array, required: true },
    selfCheckEveryMinutes: { type: Number, required: true },
    urls: { type: Object, required: true },
});

const { t } = useI18n();
const { when } = useDateTime();
const refreshing = ref(false);

const TONES = { ok: 'success', warning: 'warning', failing: 'danger', not_configured: 'neutral' };
const tone = (status) => TONES[status] ?? 'neutral';

const alertTone = computed(() => (!props.report.ready ? 'danger' : props.report.overall === 'ok' ? 'success' : 'warning'));
const alertIcon = computed(() => (!props.report.ready ? 'ph:x-circle' : props.report.overall === 'ok' ? 'ph:check-circle' : 'ph:warning'));
const overallText = computed(() => {
    if (!props.report.ready) return t('system_health.overall.not_ready');

    return props.report.overall === 'ok' ? t('system_health.overall.ready') : t('system_health.overall.degraded');
});

const columns = computed(() => [
    { key: 'label', label: t('system_health.columns.check') },
    { key: 'status', label: t('system_health.columns.status') },
    { key: 'detail', label: t('system_health.columns.detail'), hideBelow: 'sm' },
    { key: 'critical', label: t('system_health.columns.critical'), hideBelow: 'lg' },
]);

const origin = typeof window === 'undefined' ? '' : window.location.origin;

function refresh() {
    router.reload({
        only: ['report', 'lastSelfCheck'],
        onStart: () => { refreshing.value = true; },
        onFinish: () => { refreshing.value = false; },
    });
}
</script>

<template>
    <Head :title="t('system_health.title')" />
    <div class="kit-page" data-testid="system-health">
        <PageHeader :title="t('system_health.title')" :description="t('system_health.description')">
            <template #actions>
                <Button icon="ph:arrows-clockwise" variant="secondary" :loading="refreshing" data-testid="health-refresh" @click="refresh">{{ t('system_health.refresh') }}</Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-4">
            <Alert :tone="alertTone" :icon="alertIcon" data-testid="health-overall" :data-status="report.overall" :data-ready="report.ready ? 'yes' : 'no'">
                <span class="font-semibold">{{ overallText }}</span>
                <span class="text-ink-3"> · {{ t('system_health.overall.checked_at') }}: <bdi class="tnum">{{ when(report.checked_at) }}</bdi></span>
            </Alert>

            <DataTable
                :columns="columns"
                :rows="report.checks"
                row-key="key"
                :mobile-columns="['label', 'status']"
                :title="t('system_health.checks_title')"
                :count="report.checks.length"
                data-testid="health-checks"
            >
                <template #cell-label="{ row }">
                    <div class="flex flex-col items-start" :data-testid="`health-check-${row.key}`">
                        <span class="font-semibold text-ink">{{ row.label }}</span>
                        <span class="type-caption text-ink-3 sm:hidden">{{ row.detail }}</span>
                    </div>
                </template>
                <template #cell-status="{ row }"><Badge :tone="tone(row.status)" dot :data-status="row.status">{{ row.status_label }}</Badge></template>
                <template #cell-detail="{ row }"><span class="text-ink-2">{{ row.detail }}</span></template>
                <template #cell-critical="{ row }"><span class="type-caption text-ink-3">{{ criticalKeys.includes(row.key) ? t('system_health.critical_yes') : t('system_health.critical_no') }}</span></template>
            </DataTable>

            <div class="grid gap-4 lg:grid-cols-2">
                <Card :title="t('system_health.self_check.title')" :description="t('system_health.self_check.description', { minutes: selfCheckEveryMinutes })" data-testid="health-self-check">
                    <template v-if="lastSelfCheck">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-ink-2">{{ t('system_health.self_check.last') }}:</span>
                            <Badge :tone="tone(lastSelfCheck.overall)" dot :data-status="lastSelfCheck.overall">{{ lastSelfCheck.overall_label }}</Badge>
                            <bdi class="tnum text-ink-3">{{ when(lastSelfCheck.checked_at) }}</bdi>
                        </div>
                    </template>
                    <Alert v-else tone="info" icon="ph:info" data-testid="health-self-check-never">{{ t('system_health.self_check.never') }}</Alert>
                </Card>

                <Card :title="t('system_health.probes.title')" :description="t('system_health.probes.description')" data-testid="health-probes">
                    <ul class="flex flex-col gap-3">
                        <li v-for="probe in ['live', 'ready']" :key="probe" class="flex flex-col gap-1">
                            <span class="type-caption text-ink-3">{{ t(`system_health.probes.${probe}`) }}</span>
                            <div class="flex items-center gap-2">
                                <bdi class="tnum break-all text-ink" dir="ltr">{{ origin }}{{ urls[probe] }}</bdi>
                                <CopyButton :value="`${origin}${urls[probe]}`" :label="t('system_health.probes.copy')" />
                            </div>
                        </li>
                    </ul>
                </Card>
            </div>
        </div>
    </div>
</template>
