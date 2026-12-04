<script setup>
/**
 * The landing page's call-to-action: one button, used by the hero, every plan and the closing band. It goes to the WhatsApp chat or the e-mail the
 * owner configured (config/landing.php); with neither set it is disabled, and `ContactNotice` explains why. It never invents a destination.
 */
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Button } from '@kit';
import { useI18n } from '../../composables/useI18n';

defineProps({
    variant: { type: String, default: 'primary' },
    size: { type: String, default: 'md' },
    block: { type: Boolean, default: false },
    /** Where the button goes while no channel is configured. Without it the button is disabled (the closing band, next to the notice that says why). */
    fallbackHref: { type: String, default: null },
});

const { t } = useI18n();
const contact = computed(() => usePage().props.contact);
const icon = computed(() => (contact.value?.channel === 'whatsapp' ? 'ph:whatsapp-logo' : 'ph:envelope-simple'));
const aria = computed(() => (contact.value ? t(`landing.contact.cta_aria_${contact.value.channel}`) : undefined));
</script>

<template>
    <Button
        :href="contact?.url ?? fallbackHref ?? undefined"
        :disabled="!contact && !fallbackHref"
        :variant="variant"
        :size="size"
        :block="block"
        :icon="icon"
        :aria-label="aria"
        data-testid="landing-cta"
        :data-channel="contact?.channel ?? 'none'"
    >{{ t('landing.contact.cta') }}</Button>
</template>
