<script setup>
/** Says why the call-to-action is disabled: no contact channel is configured yet. Renders nothing once one is. */
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Alert } from '@kit';
import { useI18n } from '../../composables/useI18n';

const { t } = useI18n();
const missing = computed(() => !usePage().props.contact);
</script>

<template>
    <Alert v-if="missing" tone="warning" icon="ph:info" :title="t('landing.contact.unset_title')" data-testid="landing-contact-unset">{{ t('landing.contact.unset_body') }}</Alert>
</template>
