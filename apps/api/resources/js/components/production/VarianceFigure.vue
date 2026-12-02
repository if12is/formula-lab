<script setup>
/**
 * Q-06: one variance of an actual cost against the calculated one, the same way on the batch page and in the variance list: the signed amount, the
 * signed %, which way it went (a direction, never a colour of "good or bad") and the verdict at the owner's threshold. While the threshold is not
 * set there is no verdict, and none is invented. A missing figure prints "—" with its reason.
 */
import { Badge } from '@kit';
import Num from '../Num.vue';
import { useI18n } from '../../composables/useI18n';

defineProps({
    amount: { type: String, default: null },
    pct: { type: String, default: null },
    direction: { type: String, default: null },
    verdict: { type: String, default: null },
    /** Lang key of why the figure is missing. */
    reasonKey: { type: String, default: 'production.actual_cost.no_variance' },
    decimals: { type: Number, default: 2 },
});

const { t } = useI18n();
const SIGNED = { signDisplay: 'exceptZero' };
const DIRECTION_TONES = { over: 'warning', under: 'info', equal: 'neutral' };
const VERDICT_TONES = { none: 'neutral', within: 'success', exceeds: 'danger' };
</script>

<template>
    <span v-if="amount !== null" class="flex flex-wrap items-center gap-x-2 gap-y-1" data-testid="variance" :data-direction="direction" :data-verdict="verdict ?? 'none-set'">
        <span class="tnum text-ink"><Num :value="amount" :decimals="decimals" :options="SIGNED" /></span>
        <span v-if="pct !== null" class="tnum text-ink-3"><Num :value="pct" :decimals="2" :options="SIGNED"><template #suffix> %</template></Num></span>
        <Badge v-if="direction" :tone="DIRECTION_TONES[direction]" size="sm">{{ t(`enums.cost_variance_direction.${direction}`) }}</Badge>
        <Badge v-if="verdict && verdict !== 'none'" :tone="VERDICT_TONES[verdict]" dot size="sm">{{ t(`enums.deviation_verdict.${verdict}`) }}</Badge>
    </span>
    <Num v-else :value="null" :reason-key="reasonKey" />
</template>
