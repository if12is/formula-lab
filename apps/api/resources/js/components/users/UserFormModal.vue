<script setup>
/** A new account (U-01): name, e-mail, role and the first password the owner hands over. The server checks the password rules and that the e-mail is not taken. */
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Button, FormField, Input, Modal, PasswordInput, Select } from '@kit';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    roleOptions: { type: Array, required: true },
    passwordMinLength: { type: Number, required: true },
    urls: { type: Object, required: true },
});

const open = defineModel('open', { type: Boolean, default: false });
const { t } = useI18n();
const form = useForm({ name: '', email: '', role: undefined, password: '', password_confirmation: '' });

watch(open, (isOpen) => {
    if (isOpen) {
        form.reset();
        form.clearErrors();
    }
});

function submit() {
    form.transform((data) => ({ ...data, role: data.role ?? null })).post(props.urls.store, {
        preserveScroll: true,
        onSuccess: () => { open.value = false; },
    });
}
</script>

<template>
    <Modal v-model:open="open" :title="t('users.form.title')" :description="t('users.form.description')" size="md">
        <form id="user-form" class="grid gap-4 sm:grid-cols-2" novalidate data-testid="user-form" @submit.prevent="submit">
            <FormField :label="t('users.form.name')" :error="form.errors.name" required>
                <Input v-model="form.name" autocomplete="off" data-testid="user-name" />
            </FormField>
            <FormField :label="t('users.form.email')" :error="form.errors.email" required>
                <Input v-model="form.email" type="email" ltr autocomplete="off" data-testid="user-email" />
            </FormField>
            <div class="sm:col-span-2">
                <FormField :label="t('users.form.role')" :error="form.errors.role" required>
                    <Select v-model="form.role" :options="roleOptions" :placeholder="t('users.form.role_placeholder')" data-testid="user-role" />
                </FormField>
            </div>
            <FormField :label="t('users.form.password')" :hint="t('users.form.password_hint', { min: passwordMinLength })" :error="form.errors.password" required>
                <PasswordInput v-model="form.password" autocomplete="new-password" data-testid="user-password" />
            </FormField>
            <FormField :label="t('users.form.password_confirmation')" :error="form.errors.password_confirmation" required>
                <PasswordInput v-model="form.password_confirmation" autocomplete="new-password" data-testid="user-password-confirmation" />
            </FormField>
        </form>
        <template #footer>
            <Button variant="ghost" @click="open = false">{{ t('common.cancel') }}</Button>
            <Button type="submit" form="user-form" :loading="form.processing" data-testid="user-submit">{{ t('users.form.submit') }}</Button>
        </template>
    </Modal>
</template>
