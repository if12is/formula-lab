<script setup>
/**
 * The conflict report of the soapformulator.com data against the Codex ranges (E-08): how many records stand each way, and every property whose range
 * disagrees with the range read from the standard (conflict first). When no Codex range is stored it says so instead of showing an empty list that
 * could be mistaken for agreement.
 */
import { computed } from 'vue';
import { Alert, Card, DataTable } from '@kit';
import RangeText from './RangeText.vue';
import SoapVerdictBadge from './SoapVerdictBadge.vue';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    comparison: { type: Object, required: true },
});

const { t } = useI18n();
const columns = computed(() => [
    { key: 'oil', label: t('reference_data.soap.report.columns.oil') },
    { key: 'property', label: t('reference_data.soap.report.columns.property'), hideBelow: 'sm' },
    { key: 'verdict', label: t('reference_data.soap.report.columns.verdict') },
    { key: 'soap', label: t('reference_data.soap.report.columns.soap'), hideBelow: 'sm' },
    { key: 'codex', label: t('reference_data.soap.report.columns.codex'), hideBelow: 'sm' },
]);
const counts = computed(() => ['conflict', 'partial', 'consistent', 'no_codex'].map((verdict) => ({ verdict, label: t(`reference_data.soap.report.${verdict}`), count: props.comparison.by_verdict[verdict] })));
const standardCode = (standard) => standard.toUpperCase().replace('_', ' ');
</script>

<template>
    <Card :title="t('reference_data.soap.report.title')" data-testid="soap-codex-report">
        <div class="flex flex-col gap-4">
            <Alert v-if="comparison.codex_rows === 0" tone="warning" icon="ph:cloud-slash" data-testid="soap-codex-empty">{{ t('reference_data.soap.report.empty') }}</Alert>
            <p v-else class="text-body" data-testid="soap-codex-summary">{{ t('reference_data.soap.report.summary', { records: comparison.records, rows: comparison.codex_rows, values: comparison.compared_values, compared: comparison.compared_records }) }}</p>

            <ul class="flex flex-wrap gap-3" data-testid="soap-codex-counts">
                <li v-for="entry in counts" :key="entry.verdict" class="flex items-center gap-2 rounded-lg border border-line px-3 py-2">
                    <SoapVerdictBadge :verdict="entry.verdict" :label="entry.label" />
                    <bdi dir="ltr" class="tnum font-semibold" :data-testid="`soap-count-${entry.verdict}`">{{ entry.count }}</bdi>
                </li>
            </ul>

            <template v-if="comparison.codex_rows > 0">
                <p v-if="comparison.disagreements_total === 0" class="text-ink-2">{{ t('reference_data.soap.report.none') }}</p>
                <DataTable
                    v-else
                    :columns="columns"
                    :rows="comparison.disagreements"
                    row-key="key"
                    :mobile-columns="['oil', 'verdict']"
                    :title="t('reference_data.soap.report.list_title', { count: comparison.disagreements_total })"
                    data-testid="soap-codex-disagreements"
                >
                    <template #cell-oil="{ row }">
                        <span class="font-semibold" dir="auto">{{ row.name }}</span>
                        <bdi dir="ltr" class="block font-mono text-label text-ink-3">{{ row.key }}</bdi>
                        <span class="block text-label text-ink-3 sm:hidden" dir="auto">{{ row.property_label }}</span>
                    </template>
                    <template #cell-property="{ row }"><span dir="auto">{{ row.property_label }}</span></template>
                    <template #cell-verdict="{ row }"><SoapVerdictBadge :verdict="row.verdict" :label="row.verdict_label" /></template>
                    <template #cell-soap="{ row }"><RangeText :min="row.soap.min" :max="row.soap.max" :typical="row.soap.typical" /></template>
                    <template #cell-codex="{ row }">
                        <RangeText :min="row.codex.min" :max="row.codex.max" />
                        <span class="block text-label text-ink-3"><bdi dir="ltr">{{ standardCode(row.codex.standard) }}<template v-if="row.codex.page"> · {{ row.codex.page }}</template></bdi></span>
                    </template>
                </DataTable>
                <p v-if="comparison.disagreements_total > comparison.disagreements.length" class="text-label text-ink-3">{{ t('reference_data.soap.report.shown_of', { shown: comparison.disagreements.length, count: comparison.disagreements_total }) }}</p>
            </template>
        </div>
    </Card>
</template>
