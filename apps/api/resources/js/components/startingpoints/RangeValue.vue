<script setup>
/**
 * A sourced range as one line of text: "75 – 85 % v/v (typical 80)", "up to 1 %", or "typical 1.45 %". A bound the source does not state is
 * simply not shown (never 0); a row with no bound at all cannot exist. The basis (% w/w or % v/v) is always written.
 *
 *   <RangeValue :min="row.min" :typical="row.typical" :max="row.max" :basis="row.basis" />
 */
import { computed } from 'vue';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    min: { type: String, default: null },
    typical: { type: String, default: null },
    max: { type: String, default: null },
    basis: { type: String, required: true },
});

const { t } = useI18n();
const unit = computed(() => t(`starting_points.basis_short.${props.basis}`));
const parts = computed(() => {
    if (props.min !== null && props.max !== null) {
        return { main: `${props.min} – ${props.max}`, typical: props.typical };
    }
    if (props.max !== null) {
        return { prefix: t('starting_points.range.up_to'), main: props.max, typical: props.typical };
    }
    if (props.min !== null) {
        return { prefix: t('starting_points.range.from'), main: props.min, typical: props.typical };
    }

    return { prefix: t('starting_points.range.typical_only'), main: props.typical, typical: null };
});
</script>

<template>
    <span class="inline-flex flex-wrap items-baseline gap-x-1">
        <span v-if="parts.prefix" class="text-ink-3">{{ parts.prefix }}</span>
        <bdi dir="ltr" class="tnum font-semibold text-ink">{{ parts.main }}</bdi>
        <bdi dir="ltr" class="text-ink-2">{{ unit }}</bdi>
        <span v-if="parts.typical" class="text-label text-ink-3">({{ t('starting_points.range.typical') }} <bdi dir="ltr" class="tnum">{{ parts.typical }}</bdi>)</span>
    </span>
</template>
