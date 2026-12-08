<script setup>
/**
 * Two-step verification on the person's own security screen (U-08): off by default, turned on by them. Setup shows a QR code and the key (drawn here,
 * never sent to a third party), a code confirms it, then the recovery codes appear once. Turning it off asks for the password or a code.
 */
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Alert, Badge, Button, Card, CopyButton, FormField, Input, Modal, PasswordInput } from '@kit';
import QrCode from './QrCode.vue';
import RecoveryCodes from './RecoveryCodes.vue';
import { useDateTime } from '../../composables/useDateTime';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    twoFactor: { type: Object, required: true },
    recoveryCodes: { type: Array, default: null },
    urls: { type: Object, required: true },
    errors: { type: Object, default: () => ({}) },
});

const { t } = useI18n();
const { day } = useDateTime();

const confirmForm = useForm({ code: '' });
const disableForm = useForm({ password: '', code: '' });
const regenerateForm = useForm({ password: '' });
const disableOpen = ref(false);
const regenerateOpen = ref(false);
const codesDismissed = ref(false);

const visibleCodes = computed(() => (codesDismissed.value ? null : props.recoveryCodes));

function begin() {
    router.post(props.urls.begin, {}, { preserveScroll: true });
}

function cancelSetup() {
    router.delete(props.urls.cancelSetup, { preserveScroll: true });
}

function confirm() {
    confirmForm.post(props.urls.confirm, { preserveScroll: true, onSuccess: () => { codesDismissed.value = false; confirmForm.reset(); } });
}

function disable() {
    disableForm
        .transform((data) => ({ password: data.password === '' ? null : data.password, code: data.code === '' ? null : data.code }))
        .delete(props.urls.disable, { preserveScroll: true, onSuccess: () => { disableOpen.value = false; disableForm.reset(); } });
}

function regenerate() {
    regenerateForm.post(props.urls.recoveryCodes, { preserveScroll: true, onSuccess: () => { regenerateOpen.value = false; regenerateForm.reset(); codesDismissed.value = false; } });
}
</script>

<template>
    <Card :title="t('account.two_factor.title')" :description="t('account.two_factor.description')" data-testid="two-factor-card">
        <template #actions>
            <Badge :tone="twoFactor.enabled ? 'success' : 'neutral'" data-testid="two-factor-status">{{ t(twoFactor.enabled ? 'account.two_factor.status_on' : 'account.two_factor.status_off') }}</Badge>
        </template>

        <div class="flex flex-col gap-5">
            <RecoveryCodes v-if="visibleCodes" :codes="visibleCodes" @saved="codesDismissed = true" />

            <!-- Off, not started -->
            <div v-if="!twoFactor.enabled && !twoFactor.pending" class="flex flex-col items-start gap-3">
                <p class="text-ink-2">{{ t('account.two_factor.off_hint') }}</p>
                <Button icon="ph:shield-check" data-testid="two-factor-start" @click="begin">{{ t('account.two_factor.start') }}</Button>
            </div>

            <!-- Setup: scan, type the key by hand, confirm with a code -->
            <div v-else-if="!twoFactor.enabled" class="flex flex-col gap-5" data-testid="two-factor-setup">
                <h3 class="font-semibold text-ink">{{ t('account.two_factor.setup_title') }}</h3>
                <div class="flex flex-col gap-5 sm:flex-row">
                    <QrCode :value="twoFactor.pending.uri" :label="t('account.two_factor.qr_label')" class="shrink-0" />
                    <div class="flex min-w-0 flex-col gap-3">
                        <p class="text-ink-2">{{ t('account.two_factor.setup_step_scan') }}</p>
                        <p class="text-ink-2">{{ t('account.two_factor.setup_step_manual') }}</p>
                        <div class="flex min-w-0 items-center gap-2 rounded-lg border border-line bg-surface-2 px-3 py-2">
                            <span class="shrink-0 text-label text-ink-3">{{ t('account.two_factor.secret_label') }}</span>
                            <bdi dir="ltr" class="min-w-0 break-all font-mono text-sm text-ink" data-testid="two-factor-secret">{{ twoFactor.pending.secret }}</bdi>
                            <CopyButton :value="twoFactor.pending.secret" data-testid="copy-two-factor-secret" />
                        </div>
                        <p class="text-label text-ink-3">{{ t('account.two_factor.secret_note') }}</p>
                    </div>
                </div>
                <form class="flex max-w-sm flex-col gap-3" novalidate data-testid="two-factor-confirm-form" @submit.prevent="confirm">
                    <p class="text-ink-2">{{ t('account.two_factor.setup_step_confirm', { digits: twoFactor.digits }) }}</p>
                    <FormField :label="t('account.two_factor.code_label')" :error="confirmForm.errors.code" required>
                        <Input v-model="confirmForm.code" ltr inputmode="numeric" autocomplete="one-time-code" :maxlength="twoFactor.digits + 2" :invalid="!!confirmForm.errors.code" data-testid="two-factor-code" />
                    </FormField>
                    <div class="flex flex-wrap gap-2">
                        <Button type="submit" :loading="confirmForm.processing" data-testid="two-factor-confirm">{{ t('account.two_factor.confirm') }}</Button>
                        <Button variant="ghost" data-testid="two-factor-cancel-setup" @click="cancelSetup">{{ t('account.two_factor.cancel_setup') }}</Button>
                    </div>
                </form>
            </div>

            <!-- On -->
            <div v-else class="flex flex-col gap-4">
                <p v-if="twoFactor.confirmedAt" class="text-ink-2">{{ t('account.two_factor.enabled_since') }} <bdi class="tnum">{{ day(twoFactor.confirmedAt) }}</bdi></p>
                <div class="flex flex-wrap items-center gap-3" data-testid="recovery-status">
                    <span class="text-ink-2">{{ t('account.two_factor.recovery_remaining', { count: twoFactor.recoveryRemaining }) }}</span>
                    <Button variant="secondary" size="sm" icon="ph:arrows-clockwise" data-testid="recovery-regenerate" @click="regenerateOpen = true">{{ t('account.two_factor.recovery_regenerate') }}</Button>
                </div>
                <Alert v-if="errors.recovery && !regenerateOpen" tone="danger">{{ errors.recovery }}</Alert>
                <div>
                    <Button variant="danger-soft" icon="ph:shield-slash" data-testid="two-factor-disable-open" @click="disableOpen = true">{{ t('account.two_factor.disable_open') }}</Button>
                </div>
            </div>
        </div>

        <Modal v-model:open="disableOpen" :title="t('account.two_factor.disable_title')" :description="t('account.two_factor.disable_description')" size="md">
            <form id="two-factor-disable-form" class="flex flex-col gap-4" novalidate data-testid="two-factor-disable-form" @submit.prevent="disable">
                <Alert v-if="errors.disable || disableForm.errors.password" tone="danger" role="alert" data-testid="two-factor-disable-error">{{ errors.disable ?? disableForm.errors.password }}</Alert>
                <FormField :label="t('account.two_factor.password')">
                    <PasswordInput v-model="disableForm.password" autocomplete="current-password" data-testid="two-factor-disable-password" />
                </FormField>
                <FormField :label="t('account.two_factor.disable_code')">
                    <Input v-model="disableForm.code" ltr autocomplete="one-time-code" data-testid="two-factor-disable-code" />
                </FormField>
            </form>
            <template #footer>
                <Button variant="ghost" @click="disableOpen = false">{{ t('common.cancel') }}</Button>
                <Button type="submit" form="two-factor-disable-form" variant="danger" :loading="disableForm.processing" data-testid="two-factor-disable-submit">{{ t('account.two_factor.disable_submit') }}</Button>
            </template>
        </Modal>

        <Modal v-model:open="regenerateOpen" :title="t('account.two_factor.recovery_regenerate')" :description="t('account.two_factor.recovery_regenerate_hint')" size="md">
            <form id="recovery-regenerate-form" class="flex flex-col gap-4" novalidate @submit.prevent="regenerate">
                <Alert v-if="errors.recovery" tone="danger" role="alert">{{ errors.recovery }}</Alert>
                <FormField :label="t('account.two_factor.password')" :error="regenerateForm.errors.password" required>
                    <PasswordInput v-model="regenerateForm.password" autocomplete="current-password" data-testid="recovery-regenerate-password" />
                </FormField>
            </form>
            <template #footer>
                <Button variant="ghost" @click="regenerateOpen = false">{{ t('common.cancel') }}</Button>
                <Button type="submit" form="recovery-regenerate-form" :loading="regenerateForm.processing" data-testid="recovery-regenerate-submit">{{ t('account.two_factor.recovery_regenerate') }}</Button>
            </template>
        </Modal>
    </Card>
</template>
