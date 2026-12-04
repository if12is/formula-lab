<script setup>
/**
 * Where the landed cost of a Sanad purchase stands, as one coloured badge: no shipment recorded, a shipment the engine could not complete,
 * a complete one, or the engine unavailable. One source for the intake list and the intake page.
 */
import { computed } from 'vue';
import { Badge } from '@kit';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    state: { type: String, required: true },
});

const LOOKS = {
    complete: { tone: 'success', icon: 'ph:check-circle' },
    incomplete: { tone: 'warning', icon: 'ph:warning' },
    none: { tone: 'neutral', icon: 'ph:minus-circle' },
    unavailable: { tone: 'danger', icon: 'ph:warning-circle' },
};

const { t } = useI18n();
const look = computed(() => LOOKS[props.state] ?? LOOKS.none);
</script>

<template>
    <Badge :tone="look.tone" :icon="look.icon" size="sm">{{ t(`landed.intake.landed_state.${state}`) }}</Badge>
</template>
