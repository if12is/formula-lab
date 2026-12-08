<script setup>
/**
 * The fill of a packaging BOM (H-06 / H-07): the nominal volume, the overfill %, the actual fill in mL and g by the MEASURED product density,
 * and whether it fits the container with its headspace, all as the engine worked them out for the saved figures. This card only asks for them
 * and shows them (with the density's source and confidence); nothing is added, multiplied or converted here. A figure not recorded is listed as a
 * gap, never shown as a zero. `refresh-key` changes when the fill or the lines change, which asks again.
 *
 *   <BomFillCard :url="urls.fill" :fill="bom.fill" :refresh-key="signature" @edit="open = true" />
 */
import { onMounted, ref, watch } from 'vue';
import { Alert, Button, Card, DescriptionList, Skeleton } from '@kit';
import { useI18n } from '../../composables/useI18n';
import { warningOf } from '../../lib/calculators/common';
import { getJson } from '../../lib/http';
import EngineMissing from '../explain/EngineMissing.vue';
import EngineWarnings from '../explain/EngineWarnings.vue';
import ExplainableNum from '../explain/ExplainableNum.vue';
import ConfidenceBadge from '../materials/ConfidenceBadge.vue';
import Num from '../Num.vue';
import StatusBadge from '../StatusBadge.vue';

const props = defineProps({
    url: { type: String, required: true },
    fill: { type: Object, required: true },
    refreshKey: { type: String, default: '' },
});

defineEmits(['edit']);

const { t } = useI18n();
const busy = ref(true);
const failed = ref(false);
const answer = ref(null);
let ticket = 0;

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
    <Card :title="t('packaging.bom.fill.title')" :description="t('packaging.bom.fill.description')" data-testid="bom-fill" :data-state="busy ? 'loading' : failed ? 'failed' : (answer?.state ?? 'empty')">
        <template #actions>
            <Button variant="secondary" size="sm" icon="ph:pencil-simple" data-testid="bom-fill-edit" @click="$emit('edit')">{{ t(fill.nominal_ml === null ? 'packaging.bom.fill.add' : 'packaging.bom.fill.edit') }}</Button>
        </template>

        <div v-if="busy && !answer" class="flex flex-col gap-2" role="status" :aria-label="t('packaging.bom.fill.loading')">
            <Skeleton class="h-8 w-40" />
            <Skeleton class="h-4 w-full" />
        </div>

        <Alert v-else-if="failed" tone="danger" :title="t('packaging.bom.fill.failed')">
            <Button variant="secondary" size="sm" icon="ph:arrows-clockwise" class="mt-2" @click="load">{{ t('packaging.bom.fill.retry') }}</Button>
        </Alert>

        <div v-else-if="answer" class="flex flex-col gap-4" :aria-busy="busy">
            <DescriptionList
                :columns="2"
                :items="[
                    { term: t('packaging.bom.fill.nominal'), key: 'nominal' },
                    { term: t('packaging.bom.fill.overfill'), key: 'overfill' },
                    { term: t('packaging.bom.fill.headspace'), key: 'headspace' },
                    { term: t('packaging.bom.fill.density'), key: 'density' },
                    { term: t('packaging.bom.fill.container'), key: 'container' },
                    { term: t('packaging.bom.fill.brimful'), key: 'brimful' },
                ]"
            >
                <template #nominal><Num :value="fill.nominal_ml" reason-key="packaging.bom.not_recorded"><template #suffix> {{ t('packaging.bom.fill.unit_ml') }}</template></Num></template>
                <template #overfill><Num :value="fill.overfill_pct" reason-key="packaging.bom.not_recorded"><template #suffix> %</template></Num></template>
                <template #headspace><Num :value="fill.headspace_pct" reason-key="packaging.bom.not_recorded"><template #suffix> %</template></Num></template>
                <template #density>
                    <span class="flex flex-col gap-1" data-testid="bom-fill-density">
                        <Num :value="fill.density_g_ml" reason-key="packaging.bom.not_recorded"><template #suffix> {{ t('packaging.bom.fill.unit_density') }}</template></Num>
                        <span v-if="fill.density_confidence" class="flex items-center gap-2">
                            <ConfidenceBadge :confidence="fill.density_confidence" />
                            <span class="min-w-0 truncate text-label text-ink-3" data-testid="bom-fill-density-source">{{ fill.density_source_title }}</span>
                        </span>
                    </span>
                </template>
                <template #container>
                    <span v-if="answer.container" data-testid="bom-fill-container">{{ answer.container.name }}</span>
                    <span v-else class="text-ink-3">{{ t('packaging.bom.fill.no_container') }}</span>
                </template>
                <template #brimful>
                    <span class="flex flex-col gap-1">
                        <Num :value="answer.container?.brimful_ml ?? null" reason-key="packaging.bom.not_recorded"><template #suffix> {{ t('packaging.bom.fill.unit_ml') }}</template></Num>
                        <span v-if="answer.container?.confidence" class="flex items-center gap-2">
                            <ConfidenceBadge :confidence="answer.container.confidence" />
                            <span class="min-w-0 truncate text-label text-ink-3">{{ answer.container.source_title }}</span>
                        </span>
                    </span>
                </template>
            </DescriptionList>

            <div v-if="answer.actual || answer.mass_g" class="grid gap-4 sm:grid-cols-2" data-testid="bom-fill-actual">
                <div class="flex flex-col gap-1">
                    <span class="type-label text-ink-3">{{ t('packaging.bom.fill.actual_volume') }}</span>
                    <span class="type-metric text-ink" data-testid="bom-fill-volume">
                        <ExplainableNum :traced="answer.volume_ml ?? answer.actual" :decimals="4" :label="t('packaging.bom.fill.actual_volume')" :entities="answer.entities" :sources="answer.sources">
                            <template #suffix> {{ t('packaging.bom.fill.unit_ml') }}</template>
                        </ExplainableNum>
                    </span>
                    <span v-if="answer.overfill" class="text-label text-ink-3">
                        {{ t('packaging.bom.fill.overfill_amount') }}: <Num :value="answer.overfill.value" :decimals="4"><template #suffix> {{ t('packaging.bom.fill.unit_ml') }}</template></Num>
                    </span>
                </div>
                <div v-if="answer.mass_g" class="flex flex-col gap-1">
                    <span class="type-label text-ink-3">{{ t('packaging.bom.fill.actual_mass') }}</span>
                    <span class="type-metric text-ink" data-testid="bom-fill-mass">
                        <ExplainableNum :traced="answer.mass_g" :decimals="4" :label="t('packaging.bom.fill.actual_mass')" :entities="answer.entities" :sources="answer.sources">
                            <template #suffix> {{ t('packaging.bom.fill.unit_g') }}</template>
                        </ExplainableNum>
                    </span>
                </div>
            </div>

            <div v-if="answer.check && answer.check.status !== 'UNKNOWN'" class="flex flex-col gap-2" data-testid="bom-fill-check" :data-status="answer.check.status">
                <div class="flex flex-wrap items-center gap-2">
                    <h4 class="type-h6 text-ink">{{ t('packaging.bom.fill.check_title') }}</h4>
                    <StatusBadge kind="check_status" :status="answer.check.status" />
                    <span class="text-ink">{{ t(`packaging.bom.fill.status.${answer.check.status}`) }}</span>
                </div>
                <ul class="flex flex-col divide-y divide-line rounded-lg border border-line">
                    <li v-for="row in [['headspace_amount', answer.check.headspace_ml], ['usable', answer.check.usable_ml], ['margin', answer.check.margin_ml]]" :key="row[0]" class="flex items-center justify-between gap-3 px-3 py-2">
                        <span class="text-ink-2">{{ t(`packaging.bom.fill.${row[0]}`) }}</span>
                        <ExplainableNum :traced="row[1]" :decimals="4" :label="t(`packaging.bom.fill.${row[0]}`)" :entities="answer.entities" :sources="answer.sources">
                            <template #suffix> {{ t('packaging.bom.fill.unit_ml') }}</template>
                        </ExplainableNum>
                    </li>
                    <li class="flex items-center justify-between gap-3 px-3 py-2">
                        <span class="text-ink-2">{{ t('packaging.bom.fill.fill_pct') }}</span>
                        <ExplainableNum :traced="answer.check.fill_pct" :decimals="2" :label="t('packaging.bom.fill.fill_pct')" :entities="answer.entities" :sources="answer.sources"><template #suffix> %</template></ExplainableNum>
                    </li>
                </ul>
            </div>

            <div v-if="answer.missing.length" class="flex flex-col gap-2" data-testid="bom-fill-incomplete">
                <EngineMissing :missing="answer.missing" />
                <p class="text-label text-ink-3">{{ t('packaging.bom.fill.incomplete_description') }}</p>
            </div>
            <p v-else-if="answer.state === 'empty'" class="text-ink-3" data-testid="bom-fill-empty">{{ t('packaging.bom.fill.empty') }}</p>

            <EngineWarnings :warnings="answer.warnings.map(warningOf)" />
        </div>
    </Card>
</template>
