<script setup>
/**
 * One dialog for the two changes that need a reason line (U-01): a new role, or disabling an account. The server records who did it and why in the
 * append-only access trail, and refuses to demote or disable the last active owner (its message appears under the field).
 */
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Button, FormField, Modal, Select, Textarea } from '@kit';
import { path } from '../../lib/routes';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    /** 'role' or 'disable'. */
    mode: { type: String, required: true },
    /** The account ({ id, name, role }) the change is for. */
    user: { type: Object, default: null },
    roleOptions: { type: Array, required: true },
});

const open = defineModel('open', { type: Boolean, default: false });
const { t } = useI18n();
const form = useForm({ role: undefined, reason: '' });
const isRole = computed(() => props.mode === 'role');
const prefix = computed(() => (isRole.value ? 'users.role_dialog' : 'users.disable_dialog'));

watch(open, (isOpen) => {
    if (isOpen) {
        form.defaults({ role: props.user?.role ?? undefined, reason: '' }).reset();
        form.clearErrors();
    }
});

function submit() {
    const options = { preserveScroll: true, onSuccess: () => { open.value = false; } };
    const send = form.transform((data) => ({ ...data, role: data.role ?? null, reason: data.reason === '' ? null : data.reason }));

    if (isRole.value) {
        send.put(path('users.role.update', props.user.id), options);
    } else {
        send.post(path('users.disable', props.user.id), options);
    }
}
</script>

<template>
    <Modal v-model:open="open" :title="t(`${prefix}.title`, { name: user?.name ?? '' })" :description="t(`${prefix}.description`)" size="md">
        <form id="user-change-form" class="flex flex-col gap-4" novalidate data-testid="user-change-form" @submit.prevent="submit">
            <FormField v-if="isRole" :label="t('users.role_dialog.role')" :error="form.errors.role" required>
                <Select v-model="form.role" :options="roleOptions" :placeholder="t('users.form.role_placeholder')" data-testid="change-role" />
            </FormField>
            <FormField :label="t(`${prefix}.reason`)" :error="form.errors.reason">
                <Textarea v-model="form.reason" :rows="3" data-testid="change-reason" />
            </FormField>
        </form>
        <template #footer>
            <Button variant="ghost" @click="open = false">{{ t('common.cancel') }}</Button>
            <Button type="submit" form="user-change-form" :variant="isRole ? 'primary' : 'danger'" :loading="form.processing" data-testid="change-submit">{{ t(`${prefix}.submit`) }}</Button>
        </template>
    </Modal>
</template>
