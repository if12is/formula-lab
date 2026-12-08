<script setup>
/** How a soapformulator.com value stands against the Codex range (E-08): a coloured badge with the word, never colour alone. */
import { computed } from 'vue';
import { Badge } from '@kit';

const props = defineProps({
    verdict: { type: String, required: true },
    label: { type: String, required: true },
});

const tones = { conflict: 'danger', partial: 'warning', consistent: 'success', no_codex: 'neutral' };
const tone = computed(() => tones[props.verdict] ?? 'neutral');
</script>

<template>
    <Badge :tone="tone" data-testid="soap-verdict" :data-verdict="verdict">{{ label }}</Badge>
</template>
