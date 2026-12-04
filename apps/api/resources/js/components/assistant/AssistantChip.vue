<script setup>
/**
 * One engine figure of an assistant answer (S-08): the value exactly as the tool returned it, with its unit, the confidence level and source the tool
 * reported, and a link to the screen that holds it. It is drawn only from a tool result: the model's own wording never makes a chip. A draft reading
 * (L7: an unconfirmed COA or shipping document) is drawn dashed and marked, never as data.
 *
 *   <AssistantChip :chip="{ label: 'delivered_cost', subject: 'Glycerin', value: '66', unit: 'EGP/kg', confidence: 'L2_supplier_tds', source: 'INV-1', href: '/shipments/..', draft: false }" />
 */
import { computed } from 'vue';
import { Tooltip } from '@kit';
import ConfidenceBadge from '../materials/ConfidenceBadge.vue';
import Num from '../Num.vue';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    chip: { type: Object, required: true },
});

const { t } = useI18n();
const label = computed(() => t(`assistant_ui.chips.labels.${props.chip.label}`));
</script>

<template>
    <component
        :is="chip.href ? 'a' : 'span'"
        :href="chip.href ?? undefined"
        class="inline-flex min-w-0 max-w-full flex-wrap items-center gap-x-2 gap-y-0.5 rounded-lg border bg-surface-2 px-2 py-1"
        :class="[chip.draft ? 'border-dashed border-warning' : 'border-line', chip.href ? 'hover:bg-surface-3 focus-visible:outline-2' : '']"
        :title="chip.href ? t('assistant_ui.chips.open_source') : undefined"
        :data-testid="`assistant-chip-${chip.label}`"
        :data-draft="chip.draft ? 'true' : 'false'"
        :data-tool="chip.tool"
    >
        <span class="type-caption text-ink-3">{{ label }}<template v-if="chip.subject">: <bdi dir="auto">{{ chip.subject }}</bdi></template></span>
        <span v-if="chip.value !== null" class="inline-flex items-baseline gap-1 font-semibold text-ink">
            <Num :value="chip.value" data-testid="assistant-chip-value" />
            <bdi v-if="chip.unit" dir="ltr" class="type-caption font-normal text-ink-2">{{ chip.unit }}</bdi>
        </span>
        <span v-else class="type-caption text-warning-ink">{{ t('assistant_ui.chips.draft') }}</span>
        <ConfidenceBadge v-if="chip.confidence" :confidence="chip.confidence" />
        <Tooltip v-if="chip.source" :content="chip.source">
            <bdi dir="auto" class="type-caption max-w-40 truncate text-ink-3" tabindex="0">{{ chip.source }}</bdi>
        </Tooltip>
    </component>
</template>
