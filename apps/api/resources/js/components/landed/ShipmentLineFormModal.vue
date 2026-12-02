<script setup>
/**
 * The one form for a line of a shipment (G-07), for adding and for editing: the material, the quantity (a mass unit), the invoice price per
 * that unit in the shipment currency, the optional volume and package count a charge may be allocated by, and the line's own customs duty rate
 * (which needs its source: no rate is ever assumed). Every line states the confidence of its invoice figures; its source is the shipment's
 * document unless another is chosen.
 *
 *   <ShipmentLineFormModal v-model:open="open" :shipment-id="shipment.id" :line="line" :material-options="..." ... />
 */
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Alert, Button, FormField, Modal, Select } from '@kit';
import { useI18n } from '../../composables/useI18n';
import { normalizeDecimalText } from '../../lib/engine';
import { path } from '../../lib/routes';
import DecimalField from '../form/DecimalField.vue';
import EntitySelect from '../form/EntitySelect.vue';
import SourceSelect from '../materials/SourceSelect.vue';

const props = defineProps({
    shipmentId: { type: String, required: true },
    currency: { type: String, required: true },
    line: { type: Object, default: null },
    materialOptions: { type: Array, required: true },
    unitOptions: { type: Array, required: true },
    volumeUnitOptions: { type: Array, required: true },
    confidenceOptions: { type: Array, required: true },
    sourceKindOptions: { type: Array, required: true },
    urls: { type: Object, required: true },
});

const open = defineModel('open', { type: Boolean, default: false });
const { t } = useI18n();
const editing = computed(() => props.line !== null);
const FIGURES = ['quantity', 'unit_price', 'volume', 'packages', 'duty_rate_pct'];

const initial = () => ({
    trade_material_id: props.line?.trade_material_id ?? null,
    quantity: props.line?.quantity ?? '',
    unit: props.line?.unit ?? 'kg',
    unit_price: props.line?.unit_price ?? '',
    volume: props.line?.volume ?? '',
    volume_unit: props.line?.volume_unit ?? 'L',
    packages: props.line?.packages ?? '',
    duty_rate_pct: props.line?.duty_rate_pct ?? '',
    duty_source_id: props.line?.duty_source_id ?? null,
    duty_confidence: props.line?.duty_confidence ?? undefined,
    source_id: props.line?.source_id ?? null,
    confidence: props.line?.confidence ?? undefined,
});

const form = useForm(initial());

watch(open, (isOpen) => {
    if (isOpen) {
        form.defaults(initial()).reset();
        form.clearErrors();
    }
});

function submit() {
    const send = form.transform((data) => ({
        ...data,
        ...Object.fromEntries(FIGURES.map((key) => [key, normalizeDecimalText(data[key])])),
        volume_unit: data.volume === '' ? null : data.volume_unit,
        duty_confidence: data.duty_confidence ?? null,
        confidence: data.confidence ?? null,
    }));
    const options = { preserveScroll: true, onSuccess: () => { open.value = false; } };

    if (editing.value) {
        send.put(path('shipments.lines.update', { shipment: props.shipmentId, line: props.line.id }), options);
    } else {
        send.post(path('shipments.lines.store', props.shipmentId), options);
    }
}
</script>

<template>
    <Modal v-model:open="open" :title="t(editing ? 'landed.line_form.title_edit' : 'landed.line_form.title_add')" :description="t('landed.line_form.description')" size="lg">
        <form id="shipment-line-form" class="grid gap-4 sm:grid-cols-2" novalidate data-testid="shipment-line-form" @submit.prevent="submit">
            <div class="sm:col-span-2" data-testid="shipment-line-material">
                <EntitySelect v-model="form.trade_material_id" label-key="landed.line_form.material" :options="materialOptions" :error="form.errors.trade_material_id" required />
            </div>
            <DecimalField v-model="form.quantity" label-key="landed.line_form.quantity" :error="form.errors.quantity" required />
            <FormField :label="t('landed.line_form.unit')" :error="form.errors.unit" required>
                <Select v-model="form.unit" :options="unitOptions" data-testid="shipment-line-unit" />
            </FormField>
            <DecimalField v-model="form.unit_price" label-key="landed.line_form.unit_price" :label-params="{ currency }" :hint-key="'landed.line_form.unit_price_hint'" :suffix="currency" :error="form.errors.unit_price" required class="sm:col-span-2" />

            <DecimalField v-model="form.volume" label-key="landed.line_form.volume" hint-key="landed.line_form.volume_hint" :error="form.errors.volume" />
            <FormField :label="t('landed.line_form.volume_unit')" :error="form.errors.volume_unit">
                <Select v-model="form.volume_unit" :options="volumeUnitOptions" />
            </FormField>
            <DecimalField v-model="form.packages" label-key="landed.line_form.packages" hint-key="landed.line_form.packages_hint" :error="form.errors.packages" class="sm:col-span-2" />

            <FormField :label="t('landed.line_form.confidence')" :hint="t('landed.line_form.confidence_hint')" :error="form.errors.confidence" required>
                <Select v-model="form.confidence" :options="confidenceOptions" :placeholder="t('common.select_placeholder')" data-testid="shipment-line-confidence" />
            </FormField>
            <SourceSelect v-model="form.source_id" :urls="urls" :kind-options="sourceKindOptions" :error="form.errors.source_id" label-key="landed.line_form.source" :selected-label="line?.source_title ?? ''" />

            <DecimalField v-model="form.duty_rate_pct" label-key="landed.line_form.duty_rate" hint-key="landed.line_form.duty_rate_hint" suffix="%" :error="form.errors.duty_rate_pct" class="sm:col-span-2" data-testid="shipment-line-duty" />
            <template v-if="form.duty_rate_pct !== ''">
                <SourceSelect v-model="form.duty_source_id" :urls="urls" :kind-options="sourceKindOptions" :error="form.errors.duty_source_id" label-key="landed.line_form.duty_source" :selected-label="line?.duty_source_title ?? ''" required />
                <FormField :label="t('landed.line_form.duty_confidence')" :error="form.errors.duty_confidence" required>
                    <Select v-model="form.duty_confidence" :options="confidenceOptions" :placeholder="t('common.select_placeholder')" />
                </FormField>
            </template>
            <Alert tone="info" class="sm:col-span-2">{{ t('landed.line_form.notice') }}</Alert>
        </form>
        <template #footer>
            <Button variant="ghost" @click="open = false">{{ t('common.cancel') }}</Button>
            <Button type="submit" form="shipment-line-form" :loading="form.processing" data-testid="shipment-line-submit">{{ t(editing ? 'landed.line_form.submit_edit' : 'landed.line_form.submit_add') }}</Button>
        </template>
    </Modal>
</template>
