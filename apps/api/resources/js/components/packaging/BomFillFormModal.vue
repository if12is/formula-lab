<script setup>
/**
 * The form for the fill spec of a packaging BOM (H-06 / H-07): nominal volume, overfill %, headspace % and the MEASURED product density with
 * the source and confidence of the measurement. A figure left empty shows in the fill card as missing (never zero); there is no default overfill.
 *
 *   <BomFillFormModal v-model:open="open" :bom="bom" :confidence-options="..." :source-kind-options="..." :urls="urls" />
 */
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Alert, Button, FormField, Modal, Select } from '@kit';
import { useI18n } from '../../composables/useI18n';
import { normalizeDecimalText } from '../../lib/engine';
import { path } from '../../lib/routes';
import DecimalField from '../form/DecimalField.vue';
import SourceSelect from '../materials/SourceSelect.vue';

const props = defineProps({
    bom: { type: Object, required: true },
    confidenceOptions: { type: Array, required: true },
    sourceKindOptions: { type: Array, required: true },
    urls: { type: Object, required: true },
});

const open = defineModel('open', { type: Boolean, default: false });
const { t } = useI18n();
const FIGURES = ['fill_nominal_ml', 'fill_overfill_pct', 'fill_headspace_pct', 'product_density_g_ml'];
const fill = computed(() => props.bom.fill);

const initial = () => ({
    fill_nominal_ml: fill.value.nominal_ml ?? '',
    fill_overfill_pct: fill.value.overfill_pct ?? '',
    fill_headspace_pct: fill.value.headspace_pct ?? '',
    product_density_g_ml: fill.value.density_g_ml ?? '',
    density_source_id: fill.value.density_source_id ?? null,
    density_confidence: fill.value.density_confidence ?? undefined,
});

const form = useForm(initial());

watch(open, (isOpen) => {
    if (isOpen) {
        form.defaults(initial()).reset();
        form.clearErrors();
    }
});

function submit() {
    form
        .transform((data) => ({
            ...data,
            ...Object.fromEntries(FIGURES.map((key) => [key, normalizeDecimalText(data[key])])),
            density_confidence: data.density_confidence ?? null,
        }))
        .put(path('packaging.boms.fill.update', props.bom.id), { preserveScroll: true, onSuccess: () => { open.value = false; } });
}
</script>

<template>
    <Modal v-model:open="open" :title="t('packaging.bom.fill.form.title')" :description="t('packaging.bom.fill.form.description')" size="md">
        <form id="bom-fill-form" class="grid gap-4 sm:grid-cols-2" novalidate data-testid="bom-fill-form" @submit.prevent="submit">
            <DecimalField v-model="form.fill_nominal_ml" label-key="packaging.bom.fill.form.nominal" hint-key="packaging.bom.fill.form.nominal_hint" :error="form.errors.fill_nominal_ml" class="sm:col-span-2" />
            <DecimalField v-model="form.fill_overfill_pct" label-key="packaging.bom.fill.form.overfill" hint-key="packaging.bom.fill.form.overfill_hint" suffix="%" :error="form.errors.fill_overfill_pct" />
            <DecimalField v-model="form.fill_headspace_pct" label-key="packaging.bom.fill.form.headspace" hint-key="packaging.bom.fill.form.headspace_hint" suffix="%" :error="form.errors.fill_headspace_pct" />
            <DecimalField v-model="form.product_density_g_ml" label-key="packaging.bom.fill.form.density" hint-key="packaging.bom.fill.form.density_hint" :error="form.errors.product_density_g_ml" class="sm:col-span-2" />

            <div class="sm:col-span-2">
                <SourceSelect v-model="form.density_source_id" :urls="urls" :kind-options="sourceKindOptions" :error="form.errors.density_source_id" label-key="packaging.bom.fill.form.source" :selected-label="fill.density_source_title ?? ''" />
            </div>
            <FormField :label="t('packaging.bom.fill.form.confidence')" :error="form.errors.density_confidence" class="sm:col-span-2">
                <Select v-model="form.density_confidence" :options="confidenceOptions" :placeholder="t('common.select_placeholder')" data-testid="bom-fill-confidence" />
            </FormField>
            <Alert tone="info" class="sm:col-span-2">{{ t('packaging.bom.fill.form.source_notice') }}</Alert>
        </form>
        <template #footer>
            <Button variant="ghost" @click="open = false">{{ t('common.cancel') }}</Button>
            <Button type="submit" form="bom-fill-form" :loading="form.processing" data-testid="bom-fill-submit">{{ t('packaging.bom.fill.form.submit') }}</Button>
        </template>
    </Modal>
</template>
