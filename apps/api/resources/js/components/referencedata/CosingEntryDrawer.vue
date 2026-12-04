<script setup>
/** One CosIng entry in a drawer: the identification, the conditions exactly as the annex words them, and where and when it was read. Read-only. */
import { computed } from 'vue';
import { Alert, DescriptionList, Drawer } from '@kit';
import ConfidenceBadge from '../materials/ConfidenceBadge.vue';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    entry: { type: Object, default: null },
});

const open = defineModel('open', { type: Boolean, default: false });
const { t } = useI18n();

const dash = (value) => (value === null || value === undefined || value === '' ? '—' : value);
const facts = computed(() => {
    const entry = props.entry;
    if (entry === null) {
        return [];
    }

    return [
        { term: t('reference_data.cosing.columns.annex'), value: t(`enums.cosing_annex.${entry.annex}`) },
        { term: t('reference_data.cosing.columns.ref'), value: entry.ref, mono: true },
        { term: t('reference_data.cosing.columns.name'), value: entry.name },
        { term: t('reference_data.cosing.columns.inci'), value: dash(entry.inci) },
        { term: t('reference_data.cosing.columns.cas'), value: dash(entry.cas_raw), mono: true },
        { term: t('reference_data.cosing.drawer.ec'), value: dash(entry.ec), mono: true },
        ...(entry.colour ? [{ term: t('reference_data.cosing.drawer.colour'), value: entry.colour }] : []),
        { term: t('reference_data.cosing.columns.product_type'), value: dash(entry.product_type) },
        { term: t('reference_data.cosing.columns.max'), value: dash(entry.max_raw) },
        { term: t('reference_data.cosing.drawer.other'), value: dash(entry.other) },
        { term: t('reference_data.cosing.drawer.conditions'), value: dash(entry.conditions) },
        { term: t('reference_data.cosing.drawer.regulation'), value: dash(entry.regulation) },
        { term: t('reference_data.cosing.drawer.sccs'), value: dash(entry.sccs) },
        { term: t('reference_data.cosing.drawer.cmr'), value: dash(entry.cmr) },
        { term: t('reference_data.cosing.columns.updated'), value: dash(entry.updated_on), mono: true },
        { term: t('reference_data.source.version'), value: dash(entry.version) },
        { term: t('reference_data.source.retrieved_on'), value: entry.retrieved_on, mono: true },
        { term: t('reference_data.source.confidence'), key: 'confidence' },
    ];
});
</script>

<template>
    <Drawer v-model:open="open" :title="t('reference_data.cosing.drawer.title')" :description="entry ? `${t(`enums.cosing_annex.${entry.annex}`)} · ${entry.ref}` : ''" size="md">
        <div v-if="entry" class="flex flex-col gap-4" data-testid="cosing-drawer">
            <Alert v-if="entry.removed" tone="warning" icon="ph:archive">{{ t('reference_data.cosing.drawer.removed') }}</Alert>
            <Alert tone="info" icon="ph:info">{{ t('reference_data.cosing.not_legal') }}</Alert>
            <DescriptionList :items="facts" layout="rows">
                <template #confidence><ConfidenceBadge :confidence="entry.confidence" /></template>
            </DescriptionList>
            <a v-if="entry.source_url?.startsWith('http')" :href="entry.source_url" target="_blank" rel="noopener noreferrer" class="break-all text-label text-primary-ink underline underline-offset-2"><bdi dir="ltr">{{ entry.source_url }}</bdi></a>
        </div>
    </Drawer>
</template>
