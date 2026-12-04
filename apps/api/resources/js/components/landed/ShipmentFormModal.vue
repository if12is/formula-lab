<script setup>
/**
 * The one form for the header of a shipment (G-07, G-08), for adding and for editing: its reference, supplier as text, the document the
 * invoice figures come from, the date, the invoice currency and where its dated exchange rate comes from (the exchange-rate table on the
 * shipment date, or a rate typed here with its own source), and the input VAT choice with its recoverability. A rate or choice left open
 * is never filled in: the cost then lists it as missing.
 *
 *   <ShipmentFormModal v-model:open="open" :shipment="shipment" :currency-options="..." ... />
 */
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Alert, Button, DatePicker, FormField, Input, Modal, Select, Textarea } from '@kit';
import { useI18n } from '../../composables/useI18n';
import { normalizeDecimalText } from '../../lib/engine';
import { path } from '../../lib/routes';
import DecimalField from '../form/DecimalField.vue';
import SourceSelect from '../materials/SourceSelect.vue';

const props = defineProps({
    shipment: { type: Object, default: null },
    /** Values a NEW shipment starts with (opened from a Sanad purchase); ignored when a shipment is edited. */
    prefill: { type: Object, default: null },
    currencyOptions: { type: Array, required: true },
    vatOptions: { type: Array, required: true },
    confidenceOptions: { type: Array, required: true },
    sourceKindOptions: { type: Array, required: true },
    urls: { type: Object, required: true },
});

const open = defineModel('open', { type: Boolean, default: false });
const { t } = useI18n();
const editing = computed(() => props.shipment !== null);

const seed = () => props.shipment ?? props.prefill;
const initial = () => ({
    reference: seed()?.reference ?? '',
    supplier_name: seed()?.supplier_name ?? '',
    supplier_ref: seed()?.supplier_ref ?? '',
    sanad_purchase_uuid: seed()?.sanad_purchase_uuid ?? '',
    shipment_date: seed()?.shipment_date ?? null,
    currency: seed()?.currency ?? 'EGP',
    fx_mode: seed()?.fx_mode ?? 'table',
    fx_rate: seed()?.fx_rate ?? '',
    fx_rate_date: seed()?.fx_rate_date ?? null,
    fx_source_id: seed()?.fx_source_id ?? null,
    fx_confidence: seed()?.fx_confidence ?? undefined,
    source_id: seed()?.source_id ?? null,
    vat_setting: seed()?.vat_setting ?? '',
    vat_recoverable: seed()?.vat_recoverable === undefined || seed().vat_recoverable === null ? '' : seed().vat_recoverable ? '1' : '0',
    note: seed()?.note ?? '',
});

const form = useForm(initial());
const foreign = computed(() => form.currency !== 'EGP');
const manual = computed(() => foreign.value && form.fx_mode === 'manual');
/** What the server says about the table rate of the shipment date: { rate } | { rate: null } | null while unknown. */
const lookup = ref(null);

const modeOptions = computed(() => [
    { value: 'table', label: t('landed.form.fx_modes.table') },
    { value: 'manual', label: t('landed.form.fx_modes.manual') },
]);
const vatOptions = computed(() => [{ value: '', label: t('landed.form.vat_not_chosen') }, ...props.vatOptions]);
const recoverableOptions = computed(() => [
    { value: '', label: t('landed.form.recoverable_undecided') },
    { value: '1', label: t('landed.form.recoverable_yes') },
    { value: '0', label: t('landed.form.recoverable_no') },
]);

watch(open, (isOpen) => {
    if (isOpen) {
        form.defaults(initial()).reset();
        form.clearErrors();
    }
});

// The table rate that would convert this invoice: asked of the server (the lookup the engine's inputs come from), never worked out here.
watch(() => [open.value, form.currency, form.shipment_date, form.fx_mode], async ([isOpen, currency, date, mode]) => {
    lookup.value = null;

    if (!isOpen || currency === 'EGP' || !date || mode !== 'table') {
        return;
    }

    try {
        const response = await fetch(path('settings.exchange-rates.lookup', { currency, date }), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });

        if (response.ok && form.currency === currency && form.shipment_date === date) {
            lookup.value = await response.json();
        }
    } catch {
        lookup.value = null;
    }
});

const addRateHref = computed(() => path('settings.exchange-rates.index', { new_currency: form.currency, new_date: form.shipment_date }));

function submit() {
    const options = { preserveScroll: true, onSuccess: () => { open.value = false; } };
    const send = form.transform((data) => ({
        ...data,
        fx_rate: normalizeDecimalText(data.fx_rate),
        fx_confidence: data.fx_confidence ?? null,
    }));

    if (editing.value) {
        send.put(path('shipments.update', props.shipment.id), options);
    } else {
        send.post(path('shipments.store'), options);
    }
}
</script>

<template>
    <Modal v-model:open="open" :title="t(editing ? 'landed.form.title_edit' : 'landed.form.title_create')" :description="t('landed.form.description')" size="lg">
        <form id="shipment-form" class="grid gap-4 sm:grid-cols-2" novalidate data-testid="shipment-form" @submit.prevent="submit">
            <FormField :label="t('landed.form.reference')" :error="form.errors.reference" required>
                <Input v-model="form.reference" ltr maxlength="100" data-testid="shipment-reference" />
            </FormField>
            <FormField :label="t('landed.form.shipment_date')" :hint="t('landed.form.shipment_date_hint')" :error="form.errors.shipment_date" required>
                <DatePicker v-model="form.shipment_date" data-testid="shipment-date" />
            </FormField>
            <FormField :label="t('landed.form.supplier_name')" :error="form.errors.supplier_name">
                <Input v-model="form.supplier_name" maxlength="255" data-testid="shipment-supplier" />
            </FormField>
            <FormField :label="t('landed.form.supplier_ref')" :error="form.errors.supplier_ref">
                <Input v-model="form.supplier_ref" ltr maxlength="100" />
            </FormField>
            <FormField :label="t('landed.form.sanad_purchase_uuid')" :hint="t('landed.form.sanad_purchase_hint')" :error="form.errors.sanad_purchase_uuid" class="sm:col-span-2">
                <Input v-model="form.sanad_purchase_uuid" ltr maxlength="36" />
            </FormField>
            <div class="sm:col-span-2" data-testid="shipment-source">
                <SourceSelect v-model="form.source_id" :urls="urls" :kind-options="sourceKindOptions" :error="form.errors.source_id" label-key="landed.form.source" :selected-label="shipment?.source_title ?? ''" required />
            </div>

            <FormField :label="t('landed.form.currency')" :hint="t('landed.form.currency_hint')" :error="form.errors.currency" required>
                <Select v-model="form.currency" :options="currencyOptions" data-testid="shipment-currency" />
            </FormField>
            <FormField v-if="foreign" :label="t('landed.form.fx_mode')" :error="form.errors.fx_mode" required>
                <Select v-model="form.fx_mode" :options="modeOptions" data-testid="shipment-fx-mode" />
            </FormField>

            <template v-if="foreign && form.fx_mode === 'table'">
                <Alert v-if="lookup?.rate" tone="info" icon="ph:currency-circle-dollar" class="sm:col-span-2" data-testid="shipment-fx-found">
                    {{ t('exchange_rates.lookup.found', { rate: lookup.rate.rate, date: lookup.rate.rate_date, source: lookup.rate.source_title }) }}
                </Alert>
                <Alert v-else-if="lookup && !lookup.rate" tone="warning" icon="ph:warning" class="sm:col-span-2" data-testid="shipment-fx-missing">
                    {{ t('exchange_rates.lookup.missing', { currency: form.currency, date: form.shipment_date }) }}
                    <a :href="addRateHref" class="text-primary-ink underline underline-offset-2">{{ t('exchange_rates.lookup.add') }}</a>
                </Alert>
            </template>

            <template v-if="manual">
                <DecimalField v-model="form.fx_rate" label-key="landed.form.fx_rate" hint-key="landed.form.fx_rate_hint" :error="form.errors.fx_rate" required />
                <FormField :label="t('landed.form.fx_rate_date')" :hint="t('landed.form.fx_rate_date_hint')" :error="form.errors.fx_rate_date" required>
                    <DatePicker v-model="form.fx_rate_date" data-testid="shipment-fx-date" />
                </FormField>
                <SourceSelect v-model="form.fx_source_id" :urls="urls" :kind-options="sourceKindOptions" :error="form.errors.fx_source_id" label-key="landed.form.fx_source" :selected-label="shipment?.fx_source_title ?? ''" required />
                <FormField :label="t('landed.form.fx_confidence')" :error="form.errors.fx_confidence" required>
                    <Select v-model="form.fx_confidence" :options="confidenceOptions" :placeholder="t('common.select_placeholder')" />
                </FormField>
            </template>

            <FormField :label="t('landed.form.vat_setting')" :hint="t('landed.form.vat_setting_hint')" :error="form.errors.vat_setting">
                <Select v-model="form.vat_setting" :options="vatOptions" data-testid="shipment-vat" />
            </FormField>
            <FormField :label="t('landed.form.vat_recoverable')" :hint="t('landed.form.vat_recoverable_hint')" :error="form.errors.vat_recoverable">
                <Select v-model="form.vat_recoverable" :options="recoverableOptions" data-testid="shipment-vat-recoverable" />
            </FormField>

            <FormField :label="t('landed.form.note')" :error="form.errors.note" class="sm:col-span-2">
                <Textarea v-model="form.note" :rows="2" maxlength="1000" />
            </FormField>
        </form>
        <template #footer>
            <Button variant="ghost" @click="open = false">{{ t('common.cancel') }}</Button>
            <Button type="submit" form="shipment-form" :loading="form.processing" data-testid="shipment-submit">{{ t(editing ? 'landed.form.submit_edit' : 'landed.form.submit_create') }}</Button>
        </template>
    </Modal>
</template>
