<script setup>
/**
 * One Sanad purchase at intake (S-11): per line the material and lot, what the invoice said, the delivered cost the engine worked out from the
 * shipment recorded for the purchase, and the certificate of analysis of the lot (open it, or upload one for the lot's material). The purchase
 * is Sanad's and read-only here; a figure that is not there is a dash with its reason, never a zero.
 */
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { Alert, Badge, Button, Card, DataTable, DescriptionList, PageHeader } from '@kit';
import IntakeCoaBadge from '../../../components/landed/IntakeCoaBadge.vue';
import IntakeLandedBadge from '../../../components/landed/IntakeLandedBadge.vue';
import ConfidenceBadge from '../../../components/materials/ConfidenceBadge.vue';
import Num from '../../../components/Num.vue';
import { useI18n } from '../../../composables/useI18n';

const props = defineProps({
    purchase: { type: Object, required: true },
    landed: { type: Object, required: true },
    lines: { type: Array, required: true },
    urls: { type: Object, required: true },
});

const { t } = useI18n();

const header = computed(() => [
    { key: 'date', label: t('landed.intake.columns.date') },
    { key: 'supplier', label: t('landed.intake.columns.supplier') },
    { key: 'invoice', label: t('landed.intake.columns.invoice') },
    { key: 'status', label: t('landed.intake.columns.status') },
]);

const columns = computed(() => [
    { key: 'material', label: t('landed.intake.show.material') },
    { key: 'lot', label: t('landed.intake.show.lot') },
    { key: 'quantity', label: t('landed.intake.show.quantity'), align: 'end', hideBelow: 'md' },
    { key: 'unit_cost', label: t('landed.intake.show.invoice_unit_cost'), align: 'end', hideBelow: 'lg' },
    { key: 'delivered', label: t('landed.intake.show.delivered_cost'), align: 'end' },
    { key: 'coa', label: t('landed.intake.show.coa') },
]);
</script>

<template>
    <Head :title="t('landed.intake.show.title')" />
    <div class="kit-page is-full">
        <PageHeader :title="t('landed.intake.show.title')" :description="t('landed.intake.show.description')">
            <template #actions>
                <Link :href="urls.list" class="type-body text-primary underline-offset-2 hover:underline">{{ t('landed.intake.back') }}</Link>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-4">
            <Card :title="t('landed.intake.show.purchase')">
                <DescriptionList :items="header" :columns="2">
                    <template #date><bdi dir="ltr" class="tnum">{{ purchase.purchase_date }}</bdi></template>
                    <template #supplier>
                        <span v-if="purchase.supplier">{{ purchase.supplier }}</span>
                        <span v-else class="text-ink-3">{{ t('landed.no_supplier') }}</span>
                    </template>
                    <template #invoice>
                        <bdi v-if="purchase.invoice_number" dir="ltr">{{ purchase.invoice_number }}</bdi>
                        <span v-else class="text-ink-3">{{ t('landed.intake.no_invoice') }}</span>
                    </template>
                    <template #status><Badge tone="neutral" size="sm">{{ purchase.status_label }}</Badge></template>
                </DescriptionList>
            </Card>

            <Card :title="t('landed.intake.show.landed_title')" data-testid="intake-landed">
                <div class="flex flex-wrap items-center gap-3">
                    <IntakeLandedBadge :state="landed.state" />
                    <Link v-if="landed.shipment" :href="landed.shipment.href" class="text-primary underline-offset-2 hover:underline" data-testid="intake-shipment-link">
                        <bdi dir="ltr">{{ landed.shipment.reference }}</bdi>
                    </Link>
                    <span v-if="landed.shipment && landed.shipment.count > 1" class="text-label text-ink-3">{{ t('landed.intake.show.newest_of', { n: landed.shipment.count }) }}</span>
                    <Button v-if="!landed.shipment" :href="landed.record_href" icon="ph:truck" size="sm" data-testid="intake-record-shipment">{{ t('landed.intake.show.record_shipment') }}</Button>
                </div>
                <Alert v-if="landed.state === 'incomplete'" tone="warning" icon="ph:warning" class="mt-3">{{ t('landed.intake.show.incomplete_note') }}</Alert>
                <Alert v-else-if="landed.state === 'none'" tone="info" icon="ph:info" class="mt-3">{{ t('landed.intake.show.none_note') }}</Alert>
                <Alert v-else-if="landed.state === 'unavailable'" tone="danger" icon="ph:warning-circle" class="mt-3">{{ t('landed.intake.show.unavailable_note') }}</Alert>
            </Card>

            <DataTable :columns="columns" :rows="lines" row-key="id" :mobile-columns="['material', 'delivered', 'coa']" :title="t('landed.intake.show.lines')" :count="lines.length">
                <template #cell-material="{ row }">
                    <Link v-if="row.material" :href="row.material.href" class="font-semibold text-ink">{{ row.material.name }}</Link>
                    <span v-else class="text-ink-2">{{ row.product ?? t('landed.intake.show.unknown_product') }}</span>
                </template>
                <template #cell-lot="{ row }">
                    <bdi v-if="row.lot" dir="ltr">{{ row.lot }}</bdi>
                    <span v-else class="text-ink-3">{{ t('landed.intake.show.no_lot') }}</span>
                </template>
                <template #cell-quantity="{ row }">
                    <span v-if="row.quantity !== null"><Num :value="row.quantity" /> <span class="text-ink-3">{{ row.uom }}</span></span>
                    <span v-else class="text-ink-3">—</span>
                </template>
                <template #cell-unit_cost="{ row }">
                    <span v-if="row.unit_cost !== null"><Num :value="row.unit_cost" /> <span class="text-ink-3">{{ row.currency }}</span></span>
                    <span v-else class="text-ink-3">—</span>
                </template>
                <template #cell-delivered="{ row }">
                    <div class="flex flex-col items-end gap-1" :data-testid="`intake-delivered-${row.id}`">
                        <span v-if="row.delivered.value !== null" class="flex items-center gap-2">
                            <Num :value="row.delivered.value" :decimals="2" /> <span class="text-ink-3">{{ t('landed.intake.show.per_kg') }}</span>
                            <ConfidenceBadge v-if="row.delivered.confidence" :confidence="row.delivered.confidence" />
                        </span>
                        <Num v-else :value="null" :reason-key="`landed.intake.delivered_state.${row.delivered.state}`" />
                        <span v-if="row.delivered.value === null" class="text-label text-ink-3">{{ t(`landed.intake.delivered_state.${row.delivered.state}`) }}</span>
                    </div>
                </template>
                <template #cell-coa="{ row }">
                    <div class="flex flex-col items-start gap-1" :data-testid="`intake-coa-${row.id}`">
                        <IntakeCoaBadge :state="row.coa.state" />
                        <Link v-if="row.coa.href" :href="row.coa.href" class="text-label text-primary underline-offset-2 hover:underline">{{ t('landed.intake.show.open_coa') }}</Link>
                        <Link v-else-if="row.coa.upload_href && row.coa.state === 'none'" :href="row.coa.upload_href" class="text-label text-primary underline-offset-2 hover:underline">{{ t('landed.intake.show.upload_coa') }}</Link>
                    </div>
                </template>
            </DataTable>
        </div>
    </div>
</template>
