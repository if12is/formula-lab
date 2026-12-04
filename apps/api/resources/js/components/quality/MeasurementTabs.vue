<script setup>
/**
 * The three measurement pages as link tabs (each its own URL). The optimizer's before/after is cost data (U-07), so a role that does not see cost is not offered it.
 *
 *   <MeasurementTabs active="batches" />
 */
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { TabNav } from '@kit';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    active: { type: String, required: true },
});

const { t } = useI18n();
const page = usePage();
const seesCost = computed(() => page.props.fieldAudience?.sees_cost !== false);
const items = computed(() => [
    ...(seesCost.value ? [{ key: 'optimizer', href: '/measurements/optimizer' }] : []),
    { key: 'batches', href: '/measurements/batches' },
    { key: 'timing', href: '/measurements/timing' },
].map((tab) => ({ label: t(`measurements.tabs.${tab.key}`), href: tab.href, active: tab.key === props.active })));
</script>

<template>
    <TabNav :items="items" :aria-label="t('measurements.title')" data-testid="measurement-tabs" />
</template>
