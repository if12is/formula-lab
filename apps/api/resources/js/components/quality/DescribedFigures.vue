<script setup>
/**
 * The engine's description of a list of measured values (count, lowest, highest, mean, median) as a row of figures. Shown as given, in the unit the
 * caller names; with nothing measured it says so instead of printing zeros. It compares the figures with nothing.
 *
 *   <DescribedFigures :figures="summary.waste" unit="%" :empty-text="t('...')" />
 */
import { computed } from 'vue';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    figures: { type: Object, default: null },
    unit: { type: String, default: '' },
    emptyText: { type: String, required: true },
});

const { t } = useI18n();
const items = computed(() => ['n', 'min', 'max', 'mean', 'median'].map((key) => ({ term: t(`measurements.summary.${key}`), description: key === 'n' ? props.figures[key] : `${props.figures[key]} ${props.unit}`.trim(), key })));
</script>

<template>
    <p v-if="!figures" class="text-label text-ink-3" data-testid="figures-empty">{{ emptyText }}</p>
    <dl v-else class="grid grid-cols-2 gap-x-6 gap-y-2 sm:grid-cols-5" data-testid="described-figures">
        <div v-for="item in items" :key="item.key" class="flex flex-col">
            <dt class="text-label text-ink-3">{{ item.term }}</dt>
            <dd class="m-0 text-ink"><bdi dir="ltr" class="tnum font-semibold" :data-figure="item.key">{{ item.description }}</bdi></dd>
        </div>
    </dl>
</template>
