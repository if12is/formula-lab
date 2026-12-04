<script setup>
/**
 * The review of one supplier invoice or bill of lading the model read (P-12): the original document beside the DRAFT shipment. Every field is shown
 * with the line it was quoted from, the model's reading confidence and what the checks found; a value the checks emptied is typed from the original.
 * The person decides every material and every charge (confirm or reject), chooses what the document does not state (the confidence of the figures
 * and each charge's allocation basis) and confirms: only then does a shipment exist, and the landed cost on its screen is the engine's. Until then
 * every figure is an unconfirmed reading (L7) and nothing calculates with it.
 */
import { computed, reactive, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { Alert, Button, Card, DatePicker, DescriptionList, FormField, Input, Modal, PageHeader, SegmentedControl, Select, Switch, Textarea } from '@kit';
import EntitySelect from '../../components/form/EntitySelect.vue';
import ShippingDraftField from '../../components/shipping/ShippingDraftField.vue';
import ShippingStatusBadge from '../../components/shipping/ShippingStatusBadge.vue';
import { useDateTime } from '../../composables/useDateTime';
import { useI18n } from '../../composables/useI18n';
import { normalizeDecimalText } from '../../lib/engine';

const props = defineProps({
    extraction: { type: Object, required: true },
    header: { type: Object, required: true },
    lines: { type: Array, required: true },
    charges: { type: Array, required: true },
    missing: { type: Array, required: true },
    issueLabels: { type: Object, required: true },
    events: { type: Array, required: true },
    decided: { type: Object, default: null },
    lookups: { type: Object, required: true },
    urls: { type: Object, required: true },
});

const { t } = useI18n();
const { when } = useDateTime();

const open = computed(() => props.extraction.status === 'extracted');
const text = (field) => field?.value ?? '';

const form = useForm({
    reference: text(props.header.reference),
    supplier_name: text(props.header.supplierName),
    supplier_ref: '',
    shipment_date: props.header.shipmentDate?.value ?? null,
    currency: text(props.header.currency),
    confidence: '',
    lines: [],
    charges: [],
});
const lineRows = reactive(props.lines.map((line) => ({
    decision: '',
    trade_material_id: line.suggestedMaterial?.id ?? null,
    quantity: text(line.fields.quantity),
    unit: text(line.fields.unit),
    unit_price: text(line.fields.unitPrice),
    packages: text(line.fields.packages),
})));
const chargeRows = reactive(props.charges.map((charge) => ({
    decision: '',
    type: text(charge.fields.type),
    amount: text(charge.fields.amount),
    currency: text(charge.fields.currency),
    allocation_basis: '',
    vat_base: false,
})));
const rejecting = ref(false);
const rejectForm = useForm({ reason: '' });

const decisionOptions = computed(() => [
    { value: 'accept', label: t('ship_docs.review.accept') },
    { value: 'reject', label: t('ship_docs.review.reject') },
]);
const filled = (value) => String(value ?? '').trim() !== '';

const counts = computed(() => {
    const decisions = [...lineRows, ...chargeRows].map((row) => row.decision);

    return { accept: decisions.filter((d) => d === 'accept').length, reject: decisions.filter((d) => d === 'reject').length, pending: decisions.filter((d) => d === '').length };
});
const lineReady = (row) => row.decision === 'reject' || (row.decision === 'accept' && filled(row.trade_material_id) && filled(row.quantity) && filled(row.unit) && filled(row.unit_price));
const chargeReady = (row) => row.decision === 'reject' || (row.decision === 'accept' && filled(row.type) && filled(row.amount) && filled(row.currency) && filled(row.allocation_basis));
const ready = computed(() => counts.value.pending === 0
    && lineRows.some((row) => row.decision === 'accept')
    && lineRows.every(lineReady) && chargeRows.every(chargeReady)
    && filled(form.reference) && Boolean(form.shipment_date) && filled(form.currency) && filled(form.confidence));

const decimal = (value) => (filled(value) ? normalizeDecimalText(value) : null);
const error = (key) => form.errors[key] ?? null;

function confirm() {
    form
        .transform((data) => ({
            ...data,
            supplier_name: filled(data.supplier_name) ? data.supplier_name.trim() : null,
            supplier_ref: filled(data.supplier_ref) ? data.supplier_ref.trim() : null,
            lines: lineRows.map((row, index) => (row.decision === 'accept'
                ? { index: index + 1, decision: 'accept', trade_material_id: row.trade_material_id, quantity: decimal(row.quantity), unit: row.unit, unit_price: decimal(row.unit_price), packages: decimal(row.packages) }
                : { index: index + 1, decision: row.decision })),
            charges: chargeRows.map((row, index) => (row.decision === 'accept'
                ? { index: index + 1, decision: 'accept', type: row.type, amount: decimal(row.amount), currency: row.currency, allocation_basis: row.allocation_basis, vat_base: row.vat_base }
                : { index: index + 1, decision: row.decision })),
        }))
        .post(props.urls.confirm, { preserveScroll: true });
}

function reject() {
    rejectForm.post(props.urls.reject, { preserveScroll: true, onSuccess: () => { rejecting.value = false; } });
}

const details = computed(() => [
    { term: t('ship_docs.review.kind'), value: t(`ship_docs.enums.kind.${props.extraction.kind}`) },
    { term: t('ship_docs.review.sha256'), value: props.extraction.file.sha256, mono: true },
]);
const HEADER_LABELS = { reference: 'reference', supplierName: 'supplier', shipmentDate: 'shipment_date', currency: 'currency' };
const ROW_LABELS = { material: 'material', quantity: 'quantity', unit: 'unit', unitPrice: 'unit_price', packages: 'packages', type: 'type', amount: 'amount', currency: 'row_currency' };
/** "lines.2.unitPrice" -> "Material 2: unit price": the server's missing[] keys are paths into the draft, never shown raw. */
function propertyLabel(property) {
    const [group, index, field] = String(property).split('.');
    if (index === undefined) {
        return t('ship_docs.review.material');
    }
    if (group === 'header') {
        return t(`ship_docs.review.${HEADER_LABELS[index] ?? index}`);
    }
    const owner = group === 'lines' ? t('ship_docs.review.line', { index }) : t('ship_docs.review.charge', { index });

    return `${owner} · ${t(`ship_docs.review.${ROW_LABELS[field] ?? field}`)}`;
}
const gapLabel = (gap) => `${propertyLabel(gap.property)} · ${t(gap.reason)}`;
</script>

<template>
    <Head :title="t('ship_docs.review.title')" />
    <div class="kit-page" data-testid="ship-docs-review" :data-status="extraction.status">
        <PageHeader :title="header.reference?.value ?? t('ship_docs.no_reference')" :description="extraction.file.name">
            <template #actions>
                <ShippingStatusBadge :status="extraction.status" />
                <Button v-if="decided?.shipment" icon="ph:truck" :href="decided.shipment.href" data-testid="ship-docs-open-shipment">{{ t('ship_docs.review.open_shipment') }}</Button>
                <Button variant="ghost" icon="ph:arrow-right" :href="urls.index">{{ t('ship_docs.review.back') }}</Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-4">
            <Alert v-if="open" tone="warning" icon="ph:warning" :title="t('ship_docs.review.unconfirmed_title')" data-testid="ship-docs-unconfirmed">{{ t('ship_docs.review.unconfirmed') }}</Alert>
            <Alert v-else-if="extraction.status === 'confirmed'" tone="success" icon="ph:seal-check" data-testid="ship-docs-confirmed">{{ t('ship_docs.review.confirmed_note') }}</Alert>
            <Alert v-else tone="info" icon="ph:prohibit" data-testid="ship-docs-rejected">{{ t('ship_docs.review.rejected_note') }}</Alert>
            <Alert v-if="extraction.text_check === 'unverified'" tone="info" icon="ph:eye" :title="t('ship_docs.review.unverified_title')" data-testid="ship-docs-unverified">{{ t('ship_docs.review.unverified') }}</Alert>
            <Alert v-if="open && missing.length" tone="warning" icon="ph:question" :title="t('ship_docs.review.missing_title')" data-testid="ship-docs-missing">
                {{ t('ship_docs.review.missing_text') }}
                <ul class="mt-2 flex list-disc flex-col gap-1 ps-5">
                    <li v-for="gap in missing" :key="gap.property + gap.reason"><bdi dir="auto" class="text-label">{{ gapLabel(gap) }}</bdi></li>
                </ul>
            </Alert>

            <div class="grid gap-4 lg:grid-cols-2">
                <div class="flex flex-col gap-4 lg:sticky lg:top-4 lg:self-start">
                    <Card :title="t('ship_docs.review.original')" data-testid="ship-docs-original">
                        <iframe v-if="extraction.file.kind === 'pdf'" :src="extraction.file.url" :title="extraction.file.name" class="h-[60dvh] w-full rounded-md border border-line bg-surface-2" data-testid="ship-docs-original-pdf" />
                        <img v-else :src="extraction.file.url" :alt="extraction.file.name" class="max-h-[60dvh] w-full rounded-md border border-line object-contain" data-testid="ship-docs-original-image" />
                        <a :href="extraction.file.url" target="_blank" rel="noopener" class="mt-3 inline-block text-label text-primary-ink underline underline-offset-2">{{ t('ship_docs.review.open_original') }}</a>
                    </Card>
                    <Card :title="t('ship_docs.review.document')">
                        <DescriptionList :items="details" :columns="1" />
                    </Card>
                    <Card :title="t('ship_docs.review.history')" data-testid="ship-docs-history">
                        <ul class="flex flex-col gap-2">
                            <li v-for="event in events" :key="event.occurred_at + event.status" class="flex flex-wrap items-center gap-2 text-label text-ink-2">
                                <ShippingStatusBadge :status="event.status" />
                                <span>{{ event.user ?? t('ship_docs.review.no_user') }}</span>
                                <bdi class="tnum text-ink-3">{{ when(event.occurred_at) }}</bdi>
                                <span v-if="event.reason" class="basis-full text-ink-3">{{ event.reason }}</span>
                            </li>
                        </ul>
                    </Card>
                </div>

                <div class="flex flex-col gap-4">
                    <Card :title="t('ship_docs.review.header_title')" data-testid="ship-docs-header">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <ShippingDraftField :field="header.reference" :label="t('ship_docs.review.reference')" :error="error('reference')" :issue-labels="issueLabels" required>
                                <Input v-model="form.reference" ltr maxlength="100" :disabled="!open" data-testid="ship-docs-reference" />
                            </ShippingDraftField>
                            <ShippingDraftField :field="header.supplierName" :label="t('ship_docs.review.supplier')" :error="error('supplier_name')" :issue-labels="issueLabels">
                                <Input v-model="form.supplier_name" maxlength="255" :disabled="!open" />
                            </ShippingDraftField>
                            <ShippingDraftField :field="header.shipmentDate" :label="t('ship_docs.review.shipment_date')" :error="error('shipment_date')" :issue-labels="issueLabels" required>
                                <DatePicker v-model="form.shipment_date" :disabled="!open" data-testid="ship-docs-date" />
                            </ShippingDraftField>
                            <ShippingDraftField :field="header.currency" :label="t('ship_docs.review.currency')" :error="error('currency')" :issue-labels="issueLabels" required>
                                <Select v-model="form.currency" :options="lookups.currencies" :placeholder="t('common.select_placeholder')" :disabled="!open" data-testid="ship-docs-currency" />
                            </ShippingDraftField>
                            <FormField v-if="open" :label="t('ship_docs.review.supplier_ref')" :error="error('supplier_ref')">
                                <Input v-model="form.supplier_ref" ltr maxlength="100" />
                            </FormField>
                            <FormField v-if="open" :label="t('ship_docs.review.confidence')" :hint="t('ship_docs.review.confidence_hint')" :error="error('confidence')" required>
                                <Select v-model="form.confidence" :options="lookups.confidences" :placeholder="t('common.select_placeholder')" data-testid="ship-docs-confidence" />
                            </FormField>
                        </div>
                    </Card>

                    <p v-if="lines.length === 0" class="text-body text-ink-2" data-testid="ship-docs-no-lines">{{ t('ship_docs.review.no_lines') }}</p>
                    <Alert v-if="form.errors.lines" tone="danger" icon="ph:warning">{{ form.errors.lines }}</Alert>
                    <Card v-for="(line, index) in lines" :key="line.index" :title="t('ship_docs.review.line', { index: line.index })" :data-testid="`ship-docs-line-${line.index}`" :data-decision="lineRows[index].decision">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <ShippingDraftField :field="line.fields.material" :label="t('ship_docs.review.material')" :hint="line.suggestedMaterial ? t('ship_docs.review.material_suggested') : null" :error="error(`lines.${index}.trade_material_id`)" :issue-labels="issueLabels" required>
                                    <EntitySelect
                                        v-model="lineRows[index].trade_material_id"
                                        bare
                                        label-key="ship_docs.review.material"
                                        :search-url="urls.materialSearch"
                                        :selected-label="line.suggestedMaterial?.name ?? ''"
                                        :disabled="!open"
                                    />
                                </ShippingDraftField>
                                <p v-if="line.fields.material.asPrinted" class="mt-1 text-label text-ink-3">{{ t('ship_docs.review.material_hint', { printed: line.fields.material.asPrinted }) }}</p>
                            </div>
                            <ShippingDraftField :field="line.fields.quantity" :label="t('ship_docs.review.quantity')" :error="error(`lines.${index}.quantity`)" :issue-labels="issueLabels" required>
                                <Input v-model="lineRows[index].quantity" ltr inputmode="decimal" :disabled="!open" :data-testid="`ship-docs-line-${line.index}-quantity`" />
                            </ShippingDraftField>
                            <ShippingDraftField :field="line.fields.unit" :label="t('ship_docs.review.unit')" :error="error(`lines.${index}.unit`)" :issue-labels="issueLabels" required>
                                <Select v-model="lineRows[index].unit" :options="lookups.units" :placeholder="t('common.select_placeholder')" :disabled="!open" />
                            </ShippingDraftField>
                            <ShippingDraftField :field="line.fields.unitPrice" :label="t('ship_docs.review.unit_price')" :error="error(`lines.${index}.unit_price`)" :issue-labels="issueLabels" required>
                                <Input v-model="lineRows[index].unit_price" ltr inputmode="decimal" :disabled="!open" :data-testid="`ship-docs-line-${line.index}-price`" />
                            </ShippingDraftField>
                            <ShippingDraftField :field="line.fields.packages" :label="t('ship_docs.review.packages')" :error="error(`lines.${index}.packages`)" :issue-labels="issueLabels">
                                <Input v-model="lineRows[index].packages" ltr inputmode="decimal" :disabled="!open" />
                            </ShippingDraftField>
                            <FormField v-if="open" :label="t('ship_docs.review.decision')" class="sm:col-span-2">
                                <SegmentedControl v-model="lineRows[index].decision" :options="decisionOptions" :data-testid="`ship-docs-line-${line.index}-decision`" />
                            </FormField>
                        </div>
                    </Card>

                    <p v-if="charges.length === 0" class="text-body text-ink-2" data-testid="ship-docs-no-charges">{{ t('ship_docs.review.no_charges') }}</p>
                    <Alert v-if="form.errors.charges" tone="danger" icon="ph:warning">{{ form.errors.charges }}</Alert>
                    <Card v-for="(charge, index) in charges" :key="charge.index" :title="t('ship_docs.review.charge', { index: charge.index })" :data-testid="`ship-docs-charge-${charge.index}`" :data-decision="chargeRows[index].decision">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <ShippingDraftField :field="charge.fields.type" :label="t('ship_docs.review.type')" :error="error(`charges.${index}.type`)" :issue-labels="issueLabels" required>
                                <Select v-model="chargeRows[index].type" :options="lookups.chargeTypes" :placeholder="t('common.select_placeholder')" :disabled="!open" />
                            </ShippingDraftField>
                            <ShippingDraftField :field="charge.fields.amount" :label="t('ship_docs.review.amount')" :error="error(`charges.${index}.amount`)" :issue-labels="issueLabels" required>
                                <Input v-model="chargeRows[index].amount" ltr inputmode="decimal" :disabled="!open" :data-testid="`ship-docs-charge-${charge.index}-amount`" />
                            </ShippingDraftField>
                            <ShippingDraftField :field="charge.fields.currency" :label="t('ship_docs.review.row_currency')" :error="error(`charges.${index}.currency`)" :issue-labels="issueLabels" required>
                                <Select v-model="chargeRows[index].currency" :options="lookups.currencies" :placeholder="t('common.select_placeholder')" :disabled="!open" />
                            </ShippingDraftField>
                            <template v-if="open">
                                <FormField :label="t('ship_docs.review.allocation_basis')" :hint="t('ship_docs.review.allocation_hint')" :error="error(`charges.${index}.allocation_basis`)" required>
                                    <Select v-model="chargeRows[index].allocation_basis" :options="lookups.allocationBases" :placeholder="t('common.select_placeholder')" :data-testid="`ship-docs-charge-${charge.index}-basis`" />
                                </FormField>
                                <Switch v-model="chargeRows[index].vat_base" :label="t('ship_docs.review.vat_base')" />
                                <FormField :label="t('ship_docs.review.decision')" class="sm:col-span-2">
                                    <SegmentedControl v-model="chargeRows[index].decision" :options="decisionOptions" :data-testid="`ship-docs-charge-${charge.index}-decision`" />
                                </FormField>
                            </template>
                        </div>
                    </Card>

                    <Card v-if="open" data-testid="ship-docs-actions">
                        <div class="flex flex-wrap items-center gap-3">
                            <p class="basis-full text-label text-ink-2" data-testid="ship-docs-counts">{{ t('ship_docs.review.counts', counts) }}</p>
                            <Button variant="ghost" icon="ph:prohibit" data-testid="ship-docs-reject-all" @click="rejecting = true">{{ t('ship_docs.review.reject_all') }}</Button>
                            <Button icon="ph:seal-check" :disabled="!ready" :loading="form.processing" data-testid="ship-docs-confirm" @click="confirm">{{ t('ship_docs.review.confirm') }}</Button>
                        </div>
                        <p v-if="!ready" class="mt-2 text-label text-ink-3" data-testid="ship-docs-confirm-hint">{{ t('ship_docs.review.confirm_hint') }}</p>
                    </Card>
                </div>
            </div>
        </div>

        <Modal v-model:open="rejecting" :title="t('ship_docs.review.reject_title')" :description="t('ship_docs.review.reject_description')" size="md">
            <form id="ship-docs-reject-form" novalidate @submit.prevent="reject">
                <FormField :label="t('ship_docs.review.reason')" :hint="t('ship_docs.review.reason_hint')" :error="rejectForm.errors.reason" required>
                    <Textarea v-model="rejectForm.reason" :rows="3" maxlength="1000" data-testid="ship-docs-reject-reason" />
                </FormField>
            </form>
            <template #footer>
                <Button variant="ghost" @click="rejecting = false">{{ t('common.cancel') }}</Button>
                <Button type="submit" form="ship-docs-reject-form" variant="danger" :loading="rejectForm.processing" data-testid="ship-docs-reject-submit">{{ t('ship_docs.review.reject_all') }}</Button>
            </template>
        </Modal>
    </div>
</template>
