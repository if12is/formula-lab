<script setup>
/**
 * Uploads a supplier invoice or bill of lading (PDF or image) for the model to read into a DRAFT shipment. The type and size limits come from the
 * server's config. Reading takes a few seconds: the button shows it is working, and the review screen opens when the reading is done.
 */
import { ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Alert, Button, FileUploader, FormField, Modal } from '@kit';
import AssistantConsentPrompt from '../assistant/AssistantConsentPrompt.vue';
import { useAssistantConsent } from '../../composables/useAssistantConsent';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    upload: { type: Object, required: true },
});

const open = defineModel('open', { type: Boolean, default: false });
const { t } = useI18n();
const consent = useAssistantConsent();
// The document (with its prices) is sent to the Claude service, so reading it needs the session's consent for supplier documents (P-10).
const DOCUMENT = 'supplier_document';

const files = ref([]);
const form = useForm({ file: null });

watch(open, (isOpen) => {
    if (isOpen) {
        form.reset();
        form.clearErrors();
        files.value = [];
    }
});

function submit() {
    form
        .transform(() => ({ file: files.value[0]?.file ?? null }))
        .post(props.upload.url, { forceFormData: true, onSuccess: () => { open.value = false; } });
}
</script>

<template>
    <Modal v-model:open="open" :title="t('ship_docs.upload.title')" :description="t('ship_docs.upload.description')" size="md">
        <form id="ship-docs-upload-form" class="flex flex-col gap-4" novalidate @submit.prevent="submit">
            <FormField :label="t('ship_docs.upload.file')" :hint="t('ship_docs.upload.file_hint', { max: upload.maxMb })" :error="form.errors.file" required>
                <FileUploader v-model="files" :auto-upload="false" layout="list" :accept="upload.accept" :max-files="1" :max-size="upload.maxMb" data-testid="ship-docs-file-input" />
            </FormField>
            <Alert tone="info" icon="ph:info">{{ t('ship_docs.upload.notice') }}</Alert>
            <AssistantConsentPrompt :only="[DOCUMENT]" reason-key="assistant_ui.consent.shipping_needed" />
        </form>
        <template #footer>
            <Button variant="ghost" @click="open = false">{{ t('common.cancel') }}</Button>
            <Button type="submit" form="ship-docs-upload-form" icon="ph:magic-wand" :loading="form.processing" :disabled="files.length === 0 || !consent.allows([DOCUMENT])" data-testid="ship-docs-upload-submit">
                {{ form.processing ? t('ship_docs.upload.reading') : t('ship_docs.upload.submit') }}
            </Button>
        </template>
    </Modal>
</template>
