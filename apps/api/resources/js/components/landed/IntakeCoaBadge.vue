<script setup>
/**
 * The certificate of analysis of one received lot: the certificate's own state (extracted, confirmed, rejected) or why there is none to
 * show (no certificate yet, the line has no lot number to match, its product is not linked to a material).
 */
import { Badge } from '@kit';
import CoaStatusBadge from '../coa/CoaStatusBadge.vue';
import { useI18n } from '../../composables/useI18n';

defineProps({
    state: { type: String, required: true },
});

const { t } = useI18n();
const CERTIFICATE_STATES = ['extracted', 'confirmed', 'rejected'];
</script>

<template>
    <CoaStatusBadge v-if="CERTIFICATE_STATES.includes(state)" :status="state" />
    <Badge v-else :tone="state === 'none' ? 'warning' : 'neutral'" size="sm" dot>{{ t(`landed.intake.coa_state.${state}`) }}</Badge>
</template>
