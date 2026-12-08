<script setup>
/**
 * One value range as a reference screen prints it (soapformulator.com records, Codex ranges): "min to max", a one-sided "from" / "up to", the single
 * typical value when that is all there is, and a dash when nothing was read. The numbers are exact text from the source, never reformatted.
 */
import { computed } from 'vue';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    min: { type: String, default: null },
    max: { type: String, default: null },
    typical: { type: String, default: null },
});

const { t } = useI18n();
const hasRange = computed(() => props.min !== null || props.max !== null);
</script>

<template>
    <span class="whitespace-nowrap" data-testid="range-text">
        <template v-if="min !== null && max !== null"><bdi dir="ltr" class="tnum font-semibold">{{ min }}</bdi> {{ t('reference_data.soap.range_to') }} <bdi dir="ltr" class="tnum font-semibold">{{ max }}</bdi></template>
        <template v-else-if="min !== null">{{ t('reference_data.soap.min_only', { min }) }}</template>
        <template v-else-if="max !== null">{{ t('reference_data.soap.max_only', { max }) }}</template>
        <bdi v-else-if="typical !== null" dir="ltr" class="tnum font-semibold">{{ typical }}</bdi>
        <span v-else class="text-ink-3">—</span>
        <span v-if="hasRange && typical !== null" class="block text-label text-ink-3">{{ t('reference_data.soap.typical', { value: typical }) }}</span>
    </span>
</template>
