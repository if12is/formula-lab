<script setup>
/** One IFRA standard in a drawer: every category's limit (never a word turned into a number), the amendment, the dates and the address of the standard itself, which prevails over the overview sheet. */
import { computed } from 'vue';
import { Alert, Badge, DataTable, DescriptionList, Drawer } from '@kit';
import ConfidenceBadge from '../materials/ConfidenceBadge.vue';
import IfraLimitValue from './IfraLimitValue.vue';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    standard: { type: Object, default: null },
});

const open = defineModel('open', { type: Boolean, default: false });
const { t } = useI18n();

const dash = (value) => (value === null || value === undefined || value === '' ? '—' : value);
const columns = computed(() => [
    { key: 'category', label: t('reference_data.ifra.columns.category') },
    { key: 'limit', label: t('reference_data.ifra.drawer.limit') },
]);
const facts = computed(() => {
    const standard = props.standard;
    if (standard === null) {
        return [];
    }

    return [
        { term: t('reference_data.ifra.columns.key'), value: standard.key, mono: true },
        { term: t('reference_data.ifra.columns.cas'), value: standard.cas.length ? standard.cas.join(' · ') : t('reference_data.ifra.no_cas'), mono: true },
        { term: t('reference_data.ifra.columns.type'), key: 'types' },
        { term: t('reference_data.ifra.columns.amendment'), value: dash(standard.amendment), mono: true },
        { term: t('reference_data.ifra.drawer.published'), value: dash(standard.last_publication_year), mono: true },
        { term: t('reference_data.ifra.drawer.previous'), value: dash(standard.previous_publication_years) },
        { term: t('reference_data.ifra.drawer.new_creation'), value: dash(standard.implementation_new) },
        { term: t('reference_data.ifra.drawer.existing_creation'), value: dash(standard.implementation_existing) },
        { term: t('reference_data.ifra.drawer.property'), value: dash(standard.intrinsic_property) },
        { term: t('reference_data.source.version'), value: dash(standard.version) },
        { term: t('reference_data.source.retrieved_on'), value: standard.retrieved_on, mono: true },
        { term: t('reference_data.source.confidence'), key: 'confidence' },
    ];
});
</script>

<template>
    <Drawer v-model:open="open" :title="t('reference_data.ifra.drawer.title')" :description="standard ? standard.name : ''" size="md">
        <div v-if="standard" class="flex flex-col gap-4" data-testid="ifra-drawer">
            <Alert v-if="standard.removed" tone="warning" icon="ph:archive">{{ t('reference_data.ifra.drawer.removed') }}</Alert>
            <Alert tone="info" icon="ph:info">{{ t('reference_data.ifra.prevails') }}</Alert>
            <DescriptionList :items="facts" layout="rows">
                <template #types><span class="flex flex-wrap gap-1"><Badge v-for="type in standard.types" :key="type" tone="neutral">{{ t(`reference_data.ifra.types.${type}`) }}</Badge></span></template>
                <template #confidence><ConfidenceBadge :confidence="standard.confidence" /></template>
            </DescriptionList>

            <DataTable :columns="columns" :rows="standard.limits" row-key="category" :title="t('reference_data.ifra.drawer.limits')" data-testid="ifra-limits-table">
                <template #cell-category="{ row }"><span class="font-semibold">{{ t('reference_data.ifra.category', { code: row.category }) }}</span></template>
                <template #cell-limit="{ row }"><IfraLimitValue :kind="row.kind" :limit="row.limit" :raw-text="row.raw_text" /></template>
            </DataTable>

            <section v-for="(note, index) in standard.notes" :key="index" class="flex flex-col gap-1">
                <h3 v-if="index === 0" class="type-h6 text-ink">{{ t('reference_data.ifra.drawer.notes') }}</h3>
                <p dir="auto" class="whitespace-pre-line text-label text-ink-2">{{ note }}</p>
            </section>

            <a :href="standard.standard_url" target="_blank" rel="noopener noreferrer" class="break-all text-label text-primary-ink underline underline-offset-2" data-testid="standard-pdf"><bdi dir="ltr">{{ standard.standard_url }}</bdi></a>
        </div>
    </Drawer>
</template>
