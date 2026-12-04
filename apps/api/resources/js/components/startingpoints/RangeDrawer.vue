<script setup>
/**
 * One range in a drawer: the numbers, the source and where in it, the source's own words, the retrieval date, and a plain statement that
 * it is a suggestion. A derived row says how it was derived. Closing changes nothing.
 */
import { computed } from 'vue';
import { Alert, DescriptionList, Drawer } from '@kit';
import RangeValue from './RangeValue.vue';
import SourceBadge from './SourceBadge.vue';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    range: { type: Object, default: null },
});

const open = defineModel('open', { type: Boolean, default: false });
const { t } = useI18n();

const facts = computed(() => {
    const range = props.range;
    if (range === null) {
        return [];
    }

    return [
        { term: t('starting_points.drawer.family'), value: range.family },
        { term: t('starting_points.drawer.role'), value: t(`families.roles.${range.role}`) },
        ...(range.material_class ? [{ term: t('starting_points.drawer.material_class'), value: range.material_class }] : []),
        { term: t('starting_points.drawer.context'), value: t(`starting_points.contexts.${range.context}`) },
        { term: t('starting_points.drawer.range'), key: 'range' },
        { term: t('starting_points.drawer.source'), key: 'source' },
        { term: t('starting_points.drawer.locator'), value: range.locator },
        { term: t('starting_points.drawer.retrieved_on'), value: range.source.retrieved_on, mono: true },
    ];
});
</script>

<template>
    <Drawer v-model:open="open" :title="t('starting_points.drawer.title')" :description="range ? `${range.family} · ${t(`families.roles.${range.role}`)}` : ''" size="md">
        <div v-if="range" class="flex flex-col gap-4" data-testid="range-drawer">
            <Alert tone="warning" icon="ph:flask">{{ t('starting_points.suggestion_notice') }}</Alert>

            <DescriptionList :items="facts" layout="rows">
                <template #range><RangeValue :min="range.min" :typical="range.typical" :max="range.max" :basis="range.basis" /></template>
                <template #source><SourceBadge :source="range.source" :confidence="range.confidence" /></template>
            </DescriptionList>

            <section class="flex flex-col gap-1">
                <h3 class="type-h6 text-ink">{{ t('starting_points.drawer.quote') }}</h3>
                <blockquote dir="auto" class="border-s-2 border-line ps-3 text-ink-2" data-testid="range-quote">{{ range.quote }}</blockquote>
            </section>

            <section v-if="range.note" class="flex flex-col gap-1">
                <h3 class="type-h6 text-ink">{{ t('starting_points.drawer.note') }}</h3>
                <p dir="auto" class="text-ink-2">{{ range.note }}</p>
            </section>

            <Alert v-if="range.derived" tone="info" icon="ph:function">{{ t('starting_points.drawer.derived') }}</Alert>
        </div>
    </Drawer>
</template>
