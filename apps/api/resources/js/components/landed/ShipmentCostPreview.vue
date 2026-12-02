<script setup>
/**
 * The landed cost of a shipment (G-07, G-08), as the engine worked it out for the saved lines and charges (buildLandedCost). This card only
 * asks for it and shows it: nothing is allocated, converted, added or rounded here beyond the display of the engine's decimals. Each material
 * shows its delivered unit cost (a button that opens the whole calculation: invoice value, the share of each charge with its basis, the dated
 * exchange rate and the VAT), each charge shows how it was split, and when the shipment lacks anything the card lists every gap and shows no
 * cost, never a zero. `refresh-key` changes when the header, a line or a charge changes, which asks again.
 *
 *   <ShipmentCostPreview :url="urls.cost" :refresh-key="signature" />
 */
import { computed, onMounted, ref, watch } from 'vue';
import { Alert, Badge, Button, Card, Skeleton } from '@kit';
import { useI18n } from '../../composables/useI18n';
import { warningOf } from '../../lib/calculators/common';
import { getJson } from '../../lib/http';
import EngineMissing from '../explain/EngineMissing.vue';
import EngineWarnings from '../explain/EngineWarnings.vue';
import ExplainableNum from '../explain/ExplainableNum.vue';
import ConfidenceBadge from '../materials/ConfidenceBadge.vue';
import Num from '../Num.vue';

const props = defineProps({
    url: { type: String, required: true },
    refreshKey: { type: String, default: '' },
});

const { t } = useI18n();
const busy = ref(true);
const failed = ref(false);
const answer = ref(null);
let ticket = 0;

const vatText = computed(() => {
    const vat = answer.value?.vat;

    if (!vat) {
        return null;
    }

    if (vat.state === 'disabled') {
        return t('landed.preview.vat_disabled');
    }

    const treatment = vat.recoverable === null ? t('landed.preview.vat_zero_rate') : t(vat.recoverable ? 'landed.preview.vat_recoverable' : 'landed.preview.vat_not_recoverable');

    return t('landed.preview.vat_rate', { rate: vat.ratePct, treatment });
});

async function load() {
    const mine = ++ticket;
    busy.value = true;
    failed.value = false;

    try {
        const result = await getJson(props.url);

        if (mine === ticket) {
            answer.value = result;
        }
    } catch {
        if (mine === ticket) {
            answer.value = null;
            failed.value = true;
        }
    } finally {
        if (mine === ticket) {
            busy.value = false;
        }
    }
}

onMounted(load);
watch(() => props.refreshKey, load);
</script>

<template>
    <Card :title="t('landed.preview.title')" :description="t('landed.preview.description')" data-testid="shipment-cost" :data-state="busy ? 'loading' : failed ? 'failed' : answer?.empty ? 'empty' : answer?.ok ? 'ok' : 'incomplete'">
        <div v-if="busy && !answer" class="flex flex-col gap-2" role="status" :aria-label="t('landed.preview.loading')">
            <Skeleton class="h-8 w-40" />
            <Skeleton class="h-4 w-full" />
        </div>

        <Alert v-else-if="failed" tone="danger" :title="t('landed.preview.failed')">
            <Button variant="secondary" size="sm" icon="ph:arrows-clockwise" class="mt-2" @click="load">{{ t('landed.preview.retry') }}</Button>
        </Alert>

        <p v-else-if="answer?.empty" class="text-ink-3" data-testid="shipment-cost-empty">{{ t('landed.preview.no_lines') }}</p>

        <div v-else-if="answer" class="flex flex-col gap-5" :aria-busy="busy">
            <template v-if="answer.ok">
                <div class="grid grid-cols-2 gap-3" data-testid="shipment-cost-totals">
                    <div class="flex flex-col gap-1">
                        <span class="type-label text-ink-3">{{ t('landed.preview.totals.invoice') }}</span>
                        <span class="type-h5 break-words text-ink"><Num :value="answer.totals.invoiceValueEgp" :decimals="2" /></span>
                    </div>
                    <div class="flex flex-col gap-1">
                        <span class="type-label text-ink-3">{{ t('landed.preview.totals.charges') }}</span>
                        <span class="type-h5 break-words text-ink"><Num :value="answer.totals.chargesEgp" :decimals="2" /></span>
                    </div>
                    <div class="flex flex-col gap-1">
                        <span class="type-label text-ink-3">{{ t('landed.preview.totals.vat') }}</span>
                        <span class="type-h5 break-words text-ink"><Num :value="answer.totals.vatEgp" :decimals="2" /></span>
                    </div>
                    <div class="flex flex-col gap-1">
                        <span class="type-label text-ink-3">{{ t('landed.preview.totals.delivered') }}</span>
                        <span class="type-h5 break-words text-ink" data-testid="shipment-delivered-total"><Num :value="answer.totals.deliveredValueEgp" :decimals="2" /></span>
                    </div>
                </div>
                <p v-if="vatText" class="text-label text-ink-3" data-testid="shipment-vat-text">{{ vatText }}</p>

                <div class="flex flex-col gap-2">
                    <h4 class="type-h6 text-ink">{{ t('landed.preview.lines_title') }}</h4>
                    <ul class="flex flex-col divide-y divide-line rounded-lg border border-line">
                        <li v-for="line in answer.lines" :key="line.line_id" class="flex flex-col gap-2 px-3 py-3" :data-testid="`shipment-cost-line-${line.line_id}`">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-semibold text-ink">{{ line.material }}</span>
                                <ConfidenceBadge v-if="line.confidence" :confidence="line.confidence" />
                            </div>
                            <dl class="grid grid-cols-1 gap-y-1 text-label">
                                <div class="flex justify-between gap-2"><dt class="text-ink-3">{{ t('landed.preview.line.quantity') }}</dt><dd><Num :value="line.quantity_kg" :decimals="3" /></dd></div>
                                <div class="flex justify-between gap-2"><dt class="text-ink-3">{{ t('landed.preview.line.invoice') }}</dt><dd><Num :value="line.invoice_value_egp" :decimals="2" /></dd></div>
                                <div class="flex justify-between gap-2"><dt class="text-ink-3">{{ t('landed.preview.line.charges') }}</dt><dd><Num :value="line.charges_egp" :decimals="2" /></dd></div>
                                <div v-if="line.vat_egp !== null" class="flex justify-between gap-2"><dt class="text-ink-3">{{ t('landed.preview.line.vat') }}</dt><dd><Num :value="line.vat_egp" :decimals="2" /></dd></div>
                                <div class="flex justify-between gap-2"><dt class="text-ink-3">{{ t('landed.preview.line.ex_vat_unit') }}</dt>
                                    <dd><ExplainableNum :traced="line.ex_vat_unit_cost" :decimals="4" :label="`${line.material}: ${t('landed.preview.line.ex_vat_unit')}`" :entities="answer.entities" :sources="answer.sources" /></dd>
                                </div>
                                <div class="flex justify-between gap-2"><dt class="font-semibold text-ink">{{ t('landed.preview.line.delivered_unit') }}</dt>
                                    <dd class="font-semibold text-ink" data-testid="shipment-delivered-unit">
                                        <ExplainableNum :traced="line.delivered_unit_cost" :decimals="4" :label="`${line.material}: ${t('landed.preview.line.delivered_unit')}`" :entities="answer.entities" :sources="answer.sources"><template #suffix> {{ t('landed.preview.per_kg') }}</template></ExplainableNum>
                                    </dd>
                                </div>
                            </dl>
                            <ul v-if="line.shares.length" class="flex flex-wrap gap-2" :aria-label="t('landed.preview.shares_title')">
                                <li v-for="share in line.shares" :key="share.charge_id">
                                    <Badge tone="neutral" size="sm" :data-testid="`shipment-share-${share.charge_id}-${line.line_id}`">
                                        {{ share.label }} · {{ t(`enums.allocation_basis.${share.basis}`) }} · <Num :value="share.amount" :decimals="2" /> {{ share.currency }}
                                    </Badge>
                                </li>
                            </ul>
                        </li>
                    </ul>
                </div>

                <div v-if="answer.charges.length" class="flex flex-col gap-2">
                    <h4 class="type-h6 text-ink">{{ t('landed.preview.charges_title') }}</h4>
                    <ul class="flex flex-col divide-y divide-line rounded-lg border border-line">
                        <li v-for="charge in answer.charges" :key="charge.charge_id" class="flex flex-wrap items-center justify-between gap-2 px-3 py-2" :data-testid="`shipment-charge-total-${charge.charge_id}`">
                            <span class="text-ink">{{ charge.label }} <span class="text-label text-ink-3">· {{ charge.mode === 'line_rates' ? t('landed.preview.from_line_rates') : t(`enums.allocation_basis.${charge.basis}`) }}</span></span>
                            <span class="text-ink"><Num :value="charge.amount" :decimals="2" /> {{ charge.currency }} <span v-if="charge.currency !== 'EGP'" class="text-label text-ink-3">= <Num :value="charge.amount_egp" :decimals="2" currency="EGP" /></span></span>
                        </li>
                    </ul>
                </div>
            </template>

            <div v-else-if="answer.missing.length" class="flex flex-col gap-2" data-testid="shipment-cost-incomplete">
                <EngineMissing :missing="answer.missing" />
                <p class="text-label text-ink-3">{{ t('landed.preview.incomplete_description') }}</p>
            </div>

            <EngineWarnings :warnings="answer.warnings.map(warningOf)" />
        </div>
    </Card>
</template>
