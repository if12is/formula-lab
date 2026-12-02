<script setup>
/**
 * The shipment editor (G-07, G-08): the header (supplier text, document, date, currency, the dated exchange rate and the input VAT choice),
 * its lines (material, quantity, invoice price) and its charges (freight, duty, clearance, financing, insurance, port, other, each with the
 * basis it is spread over the lines by), and the landed cost as the engine works it out for what is saved. A figure not recorded reads "not
 * recorded" and the cost then lists what is missing: nothing is ever counted as zero. Every figure has its source and confidence.
 */
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Badge, Button, Card, DataTable, DescriptionList, EmptyState, IconButton, PageHeader, useConfirm } from '@kit';
import ShipmentChargeFormModal from '../../../components/landed/ShipmentChargeFormModal.vue';
import ShipmentCostPreview from '../../../components/landed/ShipmentCostPreview.vue';
import ShipmentFormModal from '../../../components/landed/ShipmentFormModal.vue';
import ShipmentLineFormModal from '../../../components/landed/ShipmentLineFormModal.vue';
import ConfidenceBadge from '../../../components/materials/ConfidenceBadge.vue';
import Num from '../../../components/Num.vue';
import { useI18n } from '../../../composables/useI18n';
import { path } from '../../../lib/routes';

const props = defineProps({
    shipment: { type: Object, required: true },
    lines: { type: Array, required: true },
    charges: { type: Array, required: true },
    materialOptions: { type: Array, required: true },
    chargeTypeOptions: { type: Array, required: true },
    basisOptions: { type: Array, required: true },
    vatOptions: { type: Array, required: true },
    chargeDefaults: { type: Object, required: true },
    unitOptions: { type: Array, required: true },
    volumeUnitOptions: { type: Array, required: true },
    currencyOptions: { type: Array, required: true },
    confidenceOptions: { type: Array, required: true },
    sourceKindOptions: { type: Array, required: true },
    formUrls: { type: Object, required: true },
    urls: { type: Object, required: true },
});

const { t } = useI18n();
const { confirm } = useConfirm();
const headerOpen = ref(false);
const lineOpen = ref(false);
const chargeOpen = ref(false);
const editingLine = ref(null);
const editingCharge = ref(null);

const lineColumns = computed(() => [
    { key: 'name', label: t('landed.lines.columns.name') },
    { key: 'quantity', label: t('landed.lines.columns.quantity') },
    { key: 'unit_price', label: t('landed.lines.columns.unit_price') },
    { key: 'duty_rate_pct', label: t('landed.lines.columns.duty_rate'), hideBelow: 'lg' },
]);
const chargeColumns = computed(() => [
    { key: 'type', label: t('landed.charges.columns.type') },
    { key: 'amount', label: t('landed.charges.columns.amount') },
    { key: 'allocation_basis', label: t('landed.charges.columns.basis'), hideBelow: 'md' },
    { key: 'vat_base', label: t('landed.charges.columns.vat_base'), hideBelow: 'lg' },
]);

const vatLabel = computed(() => {
    const setting = props.shipment.vat_setting;

    if (setting === '') {
        return null;
    }

    return props.vatOptions.find((option) => option.value === setting)?.label ?? setting;
});
const recoverableLabel = computed(() => (props.shipment.vat_recoverable === null ? t('landed.form.recoverable_undecided') : t(props.shipment.vat_recoverable ? 'landed.form.recoverable_yes' : 'landed.form.recoverable_no')));

const header = computed(() => [
    { term: t('landed.detail.date'), key: 'date' },
    { term: t('landed.detail.supplier'), key: 'supplier' },
    { term: t('landed.detail.document'), key: 'document' },
    { term: t('landed.detail.currency'), key: 'currency' },
    { term: t('landed.detail.vat'), key: 'vat' },
    { term: t('landed.detail.recoverable'), key: 'recoverable' },
]);

// The cost is asked for again whenever the header, a line or a charge changes.
const signature = computed(() => JSON.stringify([props.shipment, props.lines, props.charges]));

function addLine() {
    editingLine.value = null;
    lineOpen.value = true;
}

function editLine(row) {
    editingLine.value = row;
    lineOpen.value = true;
}

function addCharge() {
    editingCharge.value = null;
    chargeOpen.value = true;
}

function editCharge(row) {
    editingCharge.value = row;
    chargeOpen.value = true;
}

async function remove(kind, row) {
    const confirmed = await confirm({
        tone: 'danger',
        title: t(`landed.${kind}.remove_title`),
        description: t(`landed.${kind}.remove_description`),
        confirmLabel: t(`landed.${kind}.remove`),
    });

    if (confirmed) {
        router.delete(path(`shipments.${kind === 'lines' ? 'lines' : 'charges'}.destroy`, kind === 'lines' ? { shipment: props.shipment.id, line: row.id } : { shipment: props.shipment.id, charge: row.id }), { preserveScroll: true });
    }
}

async function removeShipment() {
    const confirmed = await confirm({
        tone: 'danger',
        title: t('landed.detail.delete_title'),
        description: t('landed.detail.delete_description'),
        confirmLabel: t('landed.detail.delete'),
    });

    if (confirmed) {
        router.delete(path('shipments.destroy', props.shipment.id));
    }
}
</script>

<template>
    <Head :title="shipment.reference" />
    <div class="kit-page is-full">
        <PageHeader :title="shipment.reference" :description="t('landed.detail.description')">
            <template #actions>
                <Link :href="path('shipments.index')" class="type-body text-primary underline-offset-2 hover:underline">{{ t('landed.back') }}</Link>
                <Button variant="secondary" icon="ph:pencil-simple" data-testid="shipment-edit" @click="headerOpen = true">{{ t('landed.detail.edit') }}</Button>
                <Button variant="danger-soft" icon="ph:trash" data-testid="shipment-delete" @click="removeShipment">{{ t('landed.detail.delete') }}</Button>
            </template>
        </PageHeader>

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
            <div class="flex min-w-0 flex-col gap-6">
                <Card :title="t('landed.detail.header')" data-testid="shipment-header">
                    <div class="mb-3 flex flex-wrap items-center gap-2">
                        <Badge v-if="shipment.sanad_purchase_uuid" tone="info" icon="ph:link-simple" mono>{{ t('landed.sanad_linked') }} · {{ shipment.sanad_purchase_uuid.slice(0, 8) }}</Badge>
                        <Badge v-if="shipment.fx_mode === 'manual'" tone="neutral" icon="ph:currency-circle-dollar" data-testid="shipment-fx-badge">
                            {{ t('landed.detail.manual_rate', { rate: shipment.fx_rate, date: shipment.fx_rate_date }) }}
                        </Badge>
                        <Badge v-else-if="shipment.currency !== 'EGP'" tone="neutral" icon="ph:currency-circle-dollar" data-testid="shipment-fx-badge">{{ t('landed.detail.table_rate') }}</Badge>
                    </div>
                    <DescriptionList :items="header" :columns="2">
                        <template #date><bdi dir="ltr" class="tnum">{{ shipment.shipment_date }}</bdi></template>
                        <template #supplier>
                            <span v-if="shipment.supplier_name || shipment.supplier_ref">{{ [shipment.supplier_name, shipment.supplier_ref].filter(Boolean).join(' · ') }}</span>
                            <span v-else class="text-ink-3">{{ t('landed.no_supplier') }}</span>
                        </template>
                        <template #document>{{ shipment.source_title }}</template>
                        <template #currency><bdi dir="ltr">{{ shipment.currency }}</bdi></template>
                        <template #vat>
                            <span v-if="vatLabel" data-testid="shipment-vat-label">{{ vatLabel }}</span>
                            <span v-else class="text-ink-3" data-testid="shipment-vat-label">{{ t('landed.vat_not_chosen') }}</span>
                        </template>
                        <template #recoverable><span data-testid="shipment-recoverable-label">{{ recoverableLabel }}</span></template>
                    </DescriptionList>
                    <p v-if="shipment.note" class="mt-3 text-label text-ink-3">{{ shipment.note }}</p>
                </Card>

                <Card :title="t('landed.lines.title')">
                    <template #actions>
                        <Button icon="ph:plus" size="sm" data-testid="shipment-line-add" @click="addLine">{{ t('landed.lines.add') }}</Button>
                    </template>
                    <DataTable :columns="lineColumns" :rows="lines" row-key="id" :mobile-columns="['name', 'quantity', 'unit_price']" :caption="t('landed.lines.title')">
                        <template #cell-name="{ row }">
                            <span class="flex flex-col" :data-testid="`shipment-line-${row.id}`">
                                <span class="font-semibold text-ink">{{ row.name }}</span>
                                <span class="mt-1 flex items-center gap-2">
                                    <ConfidenceBadge :confidence="row.confidence" />
                                    <span class="min-w-0 truncate text-label text-ink-3">{{ row.source_title ?? shipment.source_title }}</span>
                                </span>
                            </span>
                        </template>
                        <template #cell-quantity="{ row }"><Num :value="row.quantity" /> <span class="text-label text-ink-3">{{ row.unit }}</span></template>
                        <template #cell-unit_price="{ row }"><Num :value="row.unit_price" /> <span class="text-label text-ink-3">{{ shipment.currency }} / {{ row.unit }}</span></template>
                        <template #cell-duty_rate_pct="{ row }"><Num :value="row.duty_rate_pct" reason-key="landed.not_recorded"><template #suffix> %</template></Num></template>
                        <template #row-actions="{ row }">
                            <span class="flex justify-end gap-1">
                                <IconButton icon="ph:pencil-simple" :label="t('landed.lines.edit')" variant="ghost" size="sm" :data-testid="`shipment-line-edit-${row.id}`" @click="editLine(row)" />
                                <IconButton icon="ph:trash" :label="t('landed.lines.remove')" variant="danger-soft" size="sm" :data-testid="`shipment-line-remove-${row.id}`" @click="remove('lines', row)" />
                            </span>
                        </template>
                        <template #empty>
                            <EmptyState compact icon="ph:cube" :title="t('landed.lines.empty_title')" :description="t('landed.lines.empty_description')">
                                <template #actions><Button icon="ph:plus" @click="addLine">{{ t('landed.lines.add') }}</Button></template>
                            </EmptyState>
                        </template>
                    </DataTable>
                </Card>

                <Card :title="t('landed.charges.title')">
                    <template #actions>
                        <Button icon="ph:plus" size="sm" data-testid="shipment-charge-add" @click="addCharge">{{ t('landed.charges.add') }}</Button>
                    </template>
                    <DataTable :columns="chargeColumns" :rows="charges" row-key="id" :mobile-columns="['type', 'amount']" :caption="t('landed.charges.title')">
                        <template #cell-type="{ row }">
                            <span class="flex flex-col" :data-testid="`shipment-charge-${row.id}`">
                                <span class="font-semibold text-ink">{{ t(`enums.charge_type.${row.type}`) }}</span>
                                <span class="mt-1 flex items-center gap-2">
                                    <ConfidenceBadge :confidence="row.confidence" />
                                    <span class="min-w-0 truncate text-label text-ink-3">{{ row.source_title ?? shipment.source_title }}</span>
                                </span>
                            </span>
                        </template>
                        <template #cell-amount="{ row }">
                            <span v-if="row.mode === 'line_rates'" class="text-ink-3">{{ t('landed.charges.from_line_rates') }}</span>
                            <template v-else><Num :value="row.amount" /> <span class="text-label text-ink-3">{{ row.currency }}</span></template>
                        </template>
                        <template #cell-allocation_basis="{ row }">
                            <span v-if="row.mode === 'line_rates'" class="text-ink-3">{{ t('landed.charges.per_line') }}</span>
                            <span v-else>{{ t(`enums.allocation_basis.${row.allocation_basis}`) }}</span>
                        </template>
                        <template #cell-vat_base="{ row }">
                            <Badge :tone="row.vat_base ? 'info' : 'neutral'" size="sm">{{ t(row.vat_base ? 'landed.charges.vat_yes' : 'landed.charges.vat_no') }}</Badge>
                        </template>
                        <template #row-actions="{ row }">
                            <span class="flex justify-end gap-1">
                                <IconButton icon="ph:pencil-simple" :label="t('landed.charges.edit')" variant="ghost" size="sm" :data-testid="`shipment-charge-edit-${row.id}`" @click="editCharge(row)" />
                                <IconButton icon="ph:trash" :label="t('landed.charges.remove')" variant="danger-soft" size="sm" :data-testid="`shipment-charge-remove-${row.id}`" @click="remove('charges', row)" />
                            </span>
                        </template>
                        <template #empty>
                            <EmptyState compact icon="ph:receipt" :title="t('landed.charges.empty_title')" :description="t('landed.charges.empty_description')">
                                <template #actions><Button icon="ph:plus" @click="addCharge">{{ t('landed.charges.add') }}</Button></template>
                            </EmptyState>
                        </template>
                    </DataTable>
                </Card>
            </div>

            <div class="flex min-w-0 flex-col gap-6">
                <ShipmentCostPreview :url="urls.cost" :refresh-key="signature" />
            </div>
        </div>

        <ShipmentFormModal
            v-model:open="headerOpen"
            :shipment="shipment"
            :currency-options="currencyOptions"
            :vat-options="vatOptions"
            :confidence-options="confidenceOptions"
            :source-kind-options="sourceKindOptions"
            :urls="formUrls"
        />
        <ShipmentLineFormModal
            v-model:open="lineOpen"
            :shipment-id="shipment.id"
            :currency="shipment.currency"
            :line="editingLine"
            :material-options="materialOptions"
            :unit-options="unitOptions"
            :volume-unit-options="volumeUnitOptions"
            :confidence-options="confidenceOptions"
            :source-kind-options="sourceKindOptions"
            :urls="urls"
        />
        <ShipmentChargeFormModal
            v-model:open="chargeOpen"
            :shipment-id="shipment.id"
            :currency="shipment.currency"
            :charge="editingCharge"
            :charge-type-options="chargeTypeOptions"
            :basis-options="basisOptions"
            :charge-defaults="chargeDefaults"
            :currency-options="currencyOptions"
            :confidence-options="confidenceOptions"
            :source-kind-options="sourceKindOptions"
            :urls="urls"
        />
    </div>
</template>
