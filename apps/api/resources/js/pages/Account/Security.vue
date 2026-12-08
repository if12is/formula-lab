<script setup>
/**
 * The signed-in person's own security screen (U-08): optional two-step verification (TOTP) and their browser sessions. Every role reaches it from the user menu.
 * Two cards, each its own component; nothing here is specific to one role.
 */
import { Head, usePage } from '@inertiajs/vue3';
import { PageHeader } from '@kit';
import SessionsCard from '../../components/account/SessionsCard.vue';
import TwoFactorCard from '../../components/account/TwoFactorCard.vue';
import { useI18n } from '../../composables/useI18n';

defineProps({
    twoFactor: { type: Object, required: true },
    recoveryCodes: { type: Array, default: null },
    sessions: { type: Array, required: true },
    urls: { type: Object, required: true },
});

const { t } = useI18n();
const page = usePage();
</script>

<template>
    <Head :title="t('account.security.title')" />
    <div class="kit-page is-narrow" data-testid="account-security-page">
        <PageHeader :title="t('account.security.title')" :description="t('account.security.description')" />
        <div class="flex flex-col gap-6">
            <TwoFactorCard :two-factor="twoFactor" :recovery-codes="recoveryCodes" :urls="urls" :errors="page.props.errors ?? {}" />
            <SessionsCard :sessions="sessions" :urls="urls" />
        </div>
    </div>
</template>
