<script setup>
/**
 * Where a suggestion came from, in one place for every screen that shows one: the confidence badge (L1-L6) and the source title as a link
 * that opens the page that was read. `compact` shortens the title for a table cell.
 *
 *   <SourceBadge :source="row.source" :confidence="row.confidence" compact />
 */
import ConfidenceBadge from '../materials/ConfidenceBadge.vue';

defineProps({
    source: { type: Object, required: true },
    confidence: { type: String, required: true },
    compact: { type: Boolean, default: false },
});
</script>

<template>
    <span class="inline-flex flex-wrap items-center gap-2">
        <ConfidenceBadge :confidence="confidence" />
        <a
            v-if="source.url"
            :href="source.url"
            target="_blank"
            rel="noopener noreferrer"
            dir="auto"
            class="text-primary-ink underline underline-offset-2"
            :class="compact ? 'line-clamp-1 max-w-48 text-label' : ''"
            data-testid="source-link"
        >{{ source.title }}</a>
        <span v-else dir="auto" :class="compact ? 'line-clamp-1 max-w-48 text-label' : ''">{{ source.title }}</span>
    </span>
</template>
