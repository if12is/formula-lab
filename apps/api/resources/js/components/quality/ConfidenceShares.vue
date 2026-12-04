<script setup>
/**
 * The seven confidence levels of a set of used values as rows: the level, how many values and their share (both the engine's figures, shown as given),
 * with a bar. A level with a share can be opened (the values behind it); with nothing used no share is drawn (never a 0 %).
 *
 *   <ConfidenceShares :shares="summary.overall" @pick="(level) => setLevel(level)" />
 */
import { Progress } from '@kit';
import ConfidenceBadge from '../materials/ConfidenceBadge.vue';
import { useI18n } from '../../composables/useI18n';

defineProps({
    shares: { type: Object, required: true },
});
defineEmits(['pick']);

const { t } = useI18n();
</script>

<template>
    <ul class="flex flex-col gap-2" data-testid="confidence-shares">
        <li v-for="level in shares.levels" :key="level.confidence" class="grid grid-cols-[auto_1fr_auto] items-center gap-3" :data-level="level.confidence">
            <button type="button" class="flex min-w-0 items-center gap-2 text-start text-label text-ink hover:underline" :aria-label="t(`enums.confidence.${level.confidence}`)" @click="$emit('pick', level.confidence)">
                <ConfidenceBadge :confidence="level.confidence" />
                <span class="truncate">{{ t(`enums.confidence.${level.confidence}`) }}</span>
            </button>
            <Progress :value="level.sharePct === null ? 0 : Number(level.sharePct)" size="sm" :aria-label="t(`enums.confidence.${level.confidence}`)" />
            <span class="flex items-baseline gap-2 whitespace-nowrap text-label text-ink-2">
                <bdi dir="ltr" class="tnum font-semibold text-ink" :data-share="level.confidence">{{ level.sharePct === null ? '—' : `${level.sharePct}%` }}</bdi>
                <bdi dir="ltr" class="tnum text-ink-3">{{ level.count }}</bdi>
            </span>
        </li>
    </ul>
</template>
