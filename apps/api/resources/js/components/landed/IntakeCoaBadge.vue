<script setup>
/**
 * How sure the link between a received line and a certificate of analysis is, as one badge: verified (a person linked it), probable (the supplier
 * lot equals the certificate's lot; never verified by the system), unlinked, or no material to link to. With a certificate, its own status
 * (extracted, confirmed, rejected) follows. One source for the intake page.
 */
import { computed } from 'vue';
import { Badge } from '@kit';
import CoaStatusBadge from '../coa/CoaStatusBadge.vue';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    link: { type: String, required: true },
    status: { type: String, default: null },
});

const LOOKS = {
    verified: { tone: 'success', icon: 'ph:seal-check' },
    probable: { tone: 'info', icon: 'ph:question' },
    unlinked: { tone: 'warning', icon: 'ph:link-break' },
    no_material: { tone: 'neutral', icon: 'ph:minus-circle' },
};

const { t } = useI18n();
const look = computed(() => LOOKS[props.link] ?? LOOKS.unlinked);
</script>

<template>
    <div class="flex flex-wrap items-center gap-1.5">
        <Badge :tone="look.tone" :icon="look.icon" size="sm">{{ t(`landed.intake.link_state.${link}`) }}</Badge>
        <CoaStatusBadge v-if="status" :status="status" />
    </div>
</template>
