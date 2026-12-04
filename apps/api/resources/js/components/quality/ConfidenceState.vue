<script setup>
/**
 * The confidence of a value a calculation used, in one cell: its level badge when it has one, "not recorded" when it was used with no level, "missing"
 * when the calculation needed it and found nothing. A missing or unrecorded level is never shown as a level.
 *
 *   <ConfidenceState :confidence="row.confidence" :status="row.status" />
 */
import { Badge } from '@kit';
import ConfidenceBadge from '../materials/ConfidenceBadge.vue';
import { useI18n } from '../../composables/useI18n';

defineProps({
    confidence: { type: String, default: null },
    status: { type: String, required: true },
});

const { t } = useI18n();
const TONES = { unknown: 'warning', missing: 'danger' };
</script>

<template>
    <ConfidenceBadge v-if="status === 'known' && confidence" :confidence="confidence" :data-status="status" />
    <Badge v-else :tone="TONES[status] ?? 'neutral'" dot size="sm" :data-status="status">{{ t(`data_quality.confidence_state.${status}`) }}</Badge>
</template>
