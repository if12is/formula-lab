<script setup>
/**
 * Sign in (U-01): e-mail and password on the kit's AuthLayout (Taif Kit sign-in template, without the demo's providers and PIN). One failure message
 * for an unknown address and a wrong password (no user enumeration), a lockout message with the wait, and the theme and language switches, because a
 * visitor has no account to remember them yet. Password reset by e-mail is not offered until mail is configured (HUMAN-TODO U-01): the hint says who to ask.
 */
import { computed } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Alert, AuthLayout, Button, Checkbox, FormField, Input, LocaleSwitcher, PasswordInput, ThemeMenu } from '@kit';
import PublicLayout from '../../layouts/PublicLayout.vue';
import { useI18n } from '../../composables/useI18n';

defineOptions({ layout: PublicLayout });

const props = defineProps({
    urls: { type: Object, required: true },
});

const page = usePage();
const { t, locale } = useI18n();
const form = useForm({ email: '', password: '', remember: false });

const locales = computed(() => page.props.locale.supported);
const credentialsError = computed(() => form.errors.credentials ?? null);
const signedOut = computed(() => page.props.flash?.success ?? null);
const disabledNotice = computed(() => page.props.flash?.error ?? null);

function submit() {
    form.transform((data) => ({ ...data, remember: data.remember ? 1 : 0 })).post(props.urls.login, {
        preserveScroll: true,
        onFinish: () => form.reset('password'),
    });
}

function switchLocale(code) {
    if (code !== locale.value) {
        router.put('/settings/locale', { locale: code }, { preserveState: true, preserveScroll: true, showProgress: false });
    }
}
</script>

<template>
    <Head :title="t('access.login.page_title')" />
    <div data-testid="login-page">
        <div class="fixed end-3 top-3 z-20 flex items-center gap-1 rounded-full bg-surface/80 p-1 backdrop-blur" data-testid="login-preferences">
            <LocaleSwitcher :model-value="locale" :locales="locales" compact @update:model-value="switchLocale" />
            <ThemeMenu :nav-layout="false" />
        </div>

        <AuthLayout :title="t('access.login.title')" :description="t('access.login.description', { app: t('app.name') })">
            <Alert v-if="signedOut && !credentialsError" tone="success" icon="ph:hand-waving" class="mb-5" data-testid="login-signed-out">{{ signedOut }}</Alert>
            <Alert v-if="disabledNotice && !credentialsError" tone="warning" class="mb-5" data-testid="login-notice">{{ disabledNotice }}</Alert>
            <Alert v-if="credentialsError" tone="danger" icon="ph:warning" class="mb-5" role="alert" data-testid="login-error">{{ credentialsError }}</Alert>

            <form class="flex flex-col gap-5" novalidate data-testid="login-form" @submit.prevent="submit">
                <FormField :label="t('access.login.email')" :error="form.errors.email" required>
                    <Input v-model="form.email" type="email" ltr icon="ph:envelope-simple" autocomplete="username" :placeholder="t('access.login.email_placeholder')" size="lg" :invalid="!!credentialsError" data-testid="login-email" />
                </FormField>
                <FormField :label="t('access.login.password')" :error="form.errors.password" required>
                    <PasswordInput v-model="form.password" autocomplete="current-password" size="lg" :invalid="!!credentialsError" data-testid="login-password" />
                </FormField>
                <Checkbox v-model="form.remember" :label="t('access.login.remember')" data-testid="login-remember" />
                <Button type="submit" size="lg" block :loading="form.processing" icon-end="ph:arrow-right" data-testid="login-submit">{{ t('access.login.submit') }}</Button>
            </form>

            <template #footer>
                <span class="block font-semibold text-ink-2">{{ t('access.login.forgot_title') }}</span>
                <span data-testid="login-forgot">{{ t('access.login.forgot_hint') }}</span>
            </template>
            <template #aside>
                <p class="eyebrow mb-4 text-primary-ink">{{ t('access.login.aside_eyebrow') }}</p>
                <p class="type-h1 text-balance">{{ t('access.login.aside_statement') }}</p>
                <p class="mt-8 text-sm text-ink-3">{{ t('access.login.aside_note') }}</p>
            </template>
        </AuthLayout>
    </div>
</template>
