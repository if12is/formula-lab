<script setup>
/**
 * The code step of sign-in (U-08), for an account that turned two-step verification on: the six digits from the authenticator app, or a recovery code.
 * The browser is not signed in until the code is right. Wrong codes show one message; a lockout shows the wait. "Back" forgets the password step.
 */
import { computed, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Alert, AuthLayout, Button, FormField, Input, LocaleSwitcher, PinInput, ThemeMenu } from '@kit';
import PublicLayout from '../../layouts/PublicLayout.vue';
import { useI18n } from '../../composables/useI18n';

defineOptions({ layout: PublicLayout });

const props = defineProps({
    account: { type: String, required: true },
    pendingMinutes: { type: Number, required: true },
    digits: { type: Number, required: true },
    urls: { type: Object, required: true },
});

const page = usePage();
const { t, locale } = useI18n();
const form = useForm({ code: '' });
const pin = ref([]);
const useRecovery = ref(false);

const locales = computed(() => page.props.locale.supported);
const codeError = computed(() => form.errors.code ?? null);

function submit() {
    form.code = useRecovery.value ? form.code : pin.value.join('');
    form.post(props.urls.verify, {
        preserveScroll: true,
        onFinish: () => { form.reset('code'); pin.value = []; },
    });
}

function complete(code) {
    pin.value = code.split('');
    submit();
}

function toggle() {
    useRecovery.value = !useRecovery.value;
    form.reset('code');
    form.clearErrors();
    pin.value = [];
}

function cancel() {
    router.delete(props.urls.cancel);
}

function switchLocale(code) {
    if (code !== locale.value) {
        router.put('/settings/locale', { locale: code }, { preserveState: true, preserveScroll: true, showProgress: false });
    }
}
</script>

<template>
    <Head :title="t('account.challenge.page_title')" />
    <div data-testid="two-factor-challenge-page">
        <div class="fixed end-3 top-3 z-20 flex items-center gap-1 rounded-full bg-surface/80 p-1 backdrop-blur">
            <LocaleSwitcher :model-value="locale" :locales="locales" compact @update:model-value="switchLocale" />
            <ThemeMenu :nav-layout="false" />
        </div>

        <AuthLayout :title="t('account.challenge.title')" :description="t('account.challenge.description', { account: account, digits: digits })">
            <Alert v-if="codeError" tone="danger" icon="ph:warning" class="mb-5" role="alert" data-testid="two-factor-error">{{ codeError }}</Alert>

            <form class="flex flex-col gap-5" novalidate data-testid="two-factor-challenge-form" @submit.prevent="submit">
                <FormField v-if="!useRecovery" :label="t('account.challenge.code')">
                    <PinInput v-model="pin" :length="digits" autofocus data-testid="two-factor-pin" @complete="complete" />
                </FormField>
                <FormField v-else :label="t('account.challenge.recovery_code')">
                    <Input v-model="form.code" ltr autocomplete="one-time-code" size="lg" :invalid="!!codeError" data-testid="two-factor-recovery-input" />
                </FormField>
                <Button type="submit" size="lg" block :loading="form.processing" icon-end="ph:arrow-right" data-testid="two-factor-submit">{{ t('account.challenge.submit') }}</Button>
                <Button type="button" variant="link" data-testid="two-factor-toggle" @click="toggle">{{ useRecovery ? t('account.challenge.use_app') : t('account.challenge.use_recovery') }}</Button>
            </form>

            <template #footer>
                <span data-testid="two-factor-expires">{{ t('account.challenge.expires', { minutes: pendingMinutes }) }}</span>
                <Button variant="link" class="ms-3" data-testid="two-factor-cancel" @click="cancel">{{ t('account.challenge.cancel') }}</Button>
            </template>
        </AuthLayout>
    </div>
</template>
