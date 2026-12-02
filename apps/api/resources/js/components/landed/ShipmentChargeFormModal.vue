<script setup>
/**
 * The one form for a charge of a shipment (G-07), for adding and for editing: its type (freight, duty, clearance, financing, insurance, port,
 * other), the amount and currency, the basis it is spread over the lines by (chosen per charge; a new charge starts from the configured default of
 * its type, config/landed.php) and whether VAT is charged on it too (G-08). A duty may instead be worked from each line's own duty rate.
 *
 *   <ShipmentChargeFormModal v-model:open="open" :shipment-id="shipment.id" :charge="charge" :currency="shipment.currency" ... />
 */
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Alert, Button, FormField, Input, Modal, Select, Switch } from '@kit';
import { useI18n } from '../../composables/useI18n';
import { normalizeDecimalText } from '../../lib/engine';
import { path } from '../../lib/routes';
import DecimalField from '../form/DecimalField.vue';
import SourceSelect from '../materials/SourceSelect.vue';

const props = defineProps({
    shipmentId: { type: String, required: true },
    currency: { type: String, required: true },
    charge: { type: Object, default: null },
    chargeTypeOptions: { type: Array, required: true },
    basisOptions: { type: Array, required: true },
    chargeDefaults: { type: Object, required: true },
    currencyOptions: { type: Array, required: true },
    confidenceOptions: { type: Array, required: true },
    sourceKindOptions: { type: Array, required: true },
    urls: { type: Object, required: true },
});

const open = defineModel('open', { type: Boolean, default: false });
const { t } = useI18n();
const editing = computed(() => props.charge !== null);

const initial = () => ({
    type: props.charge?.type ?? 'freight',
    mode: props.charge?.mode ?? 'amount',
    amount: props.charge?.amount ?? '',
    currency: props.charge?.currency ?? props.currency,
    allocation_basis: props.charge?.allocation_basis ?? props.chargeDefaults.freight.basis,
    vat_base: props.charge?.vat_base ?? props.chargeDefaults.freight.vat_base,
    source_id: props.charge?.source_id ?? null,
    confidence: props.charge?.confidence ?? undefined,
    note: props.charge?.note ?? '',
});

const form = useForm(initial());
const fromRates = computed(() => form.mode === 'line_rates');
const modeOptions = computed(() => [
    { value: 'amount', label: t('landed.charge_form.modes.amount') },
    ...(form.type === 'duty' ? [{ value: 'line_rates', label: t('landed.charge_form.modes.line_rates') }] : []),
]);

watch(open, (isOpen) => {
    if (isOpen) {
        form.defaults(initial()).reset();
        form.clearErrors();
    }
});

// A new charge of a type starts from that type's configured basis and VAT flag; the person can change both.
watch(() => form.type, (type) => {
    if (!editing.value) {
        form.allocation_basis = props.chargeDefaults[type].basis;
        form.vat_base = props.chargeDefaults[type].vat_base;
    }

    if (type !== 'duty') {
        form.mode = 'amount';
    }
});

function submit() {
    const send = form.transform((data) => ({ ...data, amount: normalizeDecimalText(data.amount), confidence: data.confidence ?? null }));
    const options = { preserveScroll: true, onSuccess: () => { open.value = false; } };

    if (editing.value) {
        send.put(path('shipments.charges.update', { shipment: props.shipmentId, charge: props.charge.id }), options);
    } else {
        send.post(path('shipments.charges.store', props.shipmentId), options);
    }
}
</script>

<template>
    <Modal v-model:open="open" :title="t(editing ? 'landed.charge_form.title_edit' : 'landed.charge_form.title_add')" :description="t('landed.charge_form.description')" size="lg">
        <form id="shipment-charge-form" class="grid gap-4 sm:grid-cols-2" novalidate data-testid="shipment-charge-form" @submit.prevent="submit">
            <FormField :label="t('landed.charge_form.type')" :error="form.errors.type" required>
                <Select v-model="form.type" :options="chargeTypeOptions" data-testid="shipment-charge-type" />
            </FormField>
            <FormField v-if="form.type === 'duty'" :label="t('landed.charge_form.mode')" :hint="t('landed.charge_form.mode_hint')" :error="form.errors.mode" required>
                <Select v-model="form.mode" :options="modeOptions" data-testid="shipment-charge-mode" />
            </FormField>

            <template v-if="!fromRates">
                <DecimalField v-model="form.amount" label-key="landed.charge_form.amount" hint-key="landed.charge_form.amount_hint" :error="form.errors.amount" required />
                <FormField :label="t('landed.charge_form.currency')" :error="form.errors.currency" required>
                    <Select v-model="form.currency" :options="currencyOptions" data-testid="shipment-charge-currency" />
                </FormField>
                <FormField :label="t('landed.charge_form.basis')" :hint="t('landed.charge_form.basis_hint')" :error="form.errors.allocation_basis" required class="sm:col-span-2">
                    <Select v-model="form.allocation_basis" :options="basisOptions" data-testid="shipment-charge-basis" />
                </FormField>
            </template>
            <Alert v-else tone="info" icon="ph:percent" class="sm:col-span-2" data-testid="shipment-charge-line-rates-note">{{ t('landed.charge_form.line_rates_note') }}</Alert>

            <div class="flex flex-col gap-1 sm:col-span-2">
                <Switch v-model="form.vat_base" :label="t('landed.charge_form.vat_base')" data-testid="shipment-charge-vat-base" />
                <p class="text-label text-ink-3">{{ t('landed.charge_form.vat_base_hint') }}</p>
            </div>

            <FormField :label="t('landed.charge_form.confidence')" :error="form.errors.confidence" required>
                <Select v-model="form.confidence" :options="confidenceOptions" :placeholder="t('common.select_placeholder')" data-testid="shipment-charge-confidence" />
            </FormField>
            <SourceSelect v-model="form.source_id" :urls="urls" :kind-options="sourceKindOptions" :error="form.errors.source_id" label-key="landed.charge_form.source" :selected-label="charge?.source_title ?? ''" />
            <FormField :label="t('landed.charge_form.note')" :error="form.errors.note" class="sm:col-span-2">
                <Input v-model="form.note" maxlength="255" />
            </FormField>
        </form>
        <template #footer>
            <Button variant="ghost" @click="open = false">{{ t('common.cancel') }}</Button>
            <Button type="submit" form="shipment-charge-form" :loading="form.processing" data-testid="shipment-charge-submit">{{ t(editing ? 'landed.charge_form.submit_edit' : 'landed.charge_form.submit_add') }}</Button>
        </template>
    </Modal>
</template>
