<script setup>
/**
 * A person ties a certificate of analysis to a received line (S-11). Step 1: pick the certificate (searched among the line's material's certificates)
 * and write why. Step 2: confirm what will be recorded. The decision is saved with who, when and why and cannot be erased; a later link for the same
 * line replaces it. The system never does this on its own: a lot match is only "probable".
 */
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Alert, Button, FormField, Modal, Textarea } from '@kit';
import EntitySelect from '../form/EntitySelect.vue';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    /** { id, material, supplier_lot_no, coa: { link_url, options_url, verified } } */
    line: { type: Object, default: null },
});

const open = defineModel('open', { type: Boolean, default: false });
const { t } = useI18n();

const form = useForm({ coa_extraction_id: null, reason: '' });
const picked = ref(null);
const confirming = ref(false);

watch(open, (isOpen) => {
    if (isOpen) {
        form.reset();
        form.clearErrors();
        picked.value = null;
        confirming.value = false;
    }
});

const materialName = computed(() => props.line?.material?.name ?? props.line?.product ?? '');
const canContinue = computed(() => Boolean(form.coa_extraction_id) && form.reason.trim() !== '');

function submit() {
    form.post(props.line.coa.link_url, { preserveScroll: true, onSuccess: () => { open.value = false; }, onError: () => { confirming.value = false; } });
}
</script>

<template>
    <Modal v-model:open="open" :title="t('landed.intake.link.title')" :description="t('landed.intake.link.description', { material: materialName })" size="md">
        <form v-if="line && !confirming" id="intake-link-form" class="flex flex-col gap-4" novalidate @submit.prevent="confirming = true">
            <EntitySelect
                v-model="form.coa_extraction_id"
                label-key="landed.intake.link.certificate"
                hint-key="landed.intake.link.certificate_hint"
                :search-url="line.coa.options_url"
                :error="form.errors.coa_extraction_id"
                required
                @select="(option) => (picked = option)"
            />
            <FormField :label="t('landed.intake.link.reason')" :hint="t('landed.intake.link.reason_hint')" :error="form.errors.reason" required>
                <Textarea v-model="form.reason" :rows="3" maxlength="1000" data-testid="intake-link-reason" />
            </FormField>
        </form>
        <div v-else-if="line" class="flex flex-col gap-3" data-testid="intake-link-confirm">
            <Alert tone="warning" icon="ph:warning">{{ t('landed.intake.link.confirm_note') }}</Alert>
            <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-body">
                <dt class="text-ink-3">{{ t('landed.intake.show.material') }}</dt><dd>{{ materialName }}</dd>
                <dt class="text-ink-3">{{ t('landed.intake.show.supplier_lot') }}</dt><dd><bdi dir="ltr">{{ line.supplier_lot_no ?? t('landed.intake.show.no_supplier_lot') }}</bdi></dd>
                <dt class="text-ink-3">{{ t('landed.intake.link.certificate') }}</dt><dd><bdi dir="ltr">{{ picked?.label }}</bdi></dd>
                <dt class="text-ink-3">{{ t('landed.intake.link.reason') }}</dt><dd>{{ form.reason }}</dd>
            </dl>
            <Alert v-if="form.hasErrors" tone="danger" icon="ph:warning-circle">{{ form.errors.coa_extraction_id ?? form.errors.reason }}</Alert>
        </div>
        <template #footer>
            <Button v-if="confirming" variant="ghost" @click="confirming = false">{{ t('landed.intake.link.back') }}</Button>
            <Button v-else variant="ghost" @click="open = false">{{ t('common.cancel') }}</Button>
            <Button v-if="confirming" icon="ph:seal-check" :loading="form.processing" data-testid="intake-link-confirm-submit" @click="submit">{{ t('landed.intake.link.confirm') }}</Button>
            <Button v-else type="submit" form="intake-link-form" icon="ph:arrow-left" :disabled="!canContinue" data-testid="intake-link-continue">{{ t('landed.intake.link.continue') }}</Button>
        </template>
    </Modal>
</template>
