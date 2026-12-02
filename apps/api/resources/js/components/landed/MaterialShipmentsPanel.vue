<script setup>
/**
 * The shipments of a material, in its price area (G-07): the newest shipments that carried it with the delivered cost per kg the engine
 * worked out for each (invoice + freight, duty and the other charges), and a link to the shipments list filtered to the material. A shipment
 * that lacks a figure shows "incomplete", never a cost. Read-only: the shipments are recorded on their own page.
 *
 *   <MaterialShipmentsPanel :material-id="material.id" />
 */
import { onMounted, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Badge, Card, Skeleton } from '@kit';
import { useI18n } from '../../composables/useI18n';
import { getJson } from '../../lib/http';
import { path } from '../../lib/routes';
import ConfidenceBadge from '../materials/ConfidenceBadge.vue';
import Num from '../Num.vue';

const props = defineProps({
    materialId: { type: String, required: true },
});

const { t } = useI18n();
const data = ref(null);
const failed = ref(false);
/** A role that is not sent costs gets a 403: the panel is then left out, not shown as broken. */
const hidden = ref(false);

onMounted(async () => {
    try {
        data.value = await getJson(path('shipments.material', props.materialId));
    } catch (error) {
        hidden.value = error?.response?.status === 403;
        failed.value = true;
    }
});
</script>

<template>
    <Card v-if="!hidden" :title="t('landed.material_panel.title')" :description="t('landed.material_panel.description')" data-testid="material-shipments">
        <Skeleton v-if="!data && !failed" class="h-12 w-full" />
        <p v-else-if="failed" class="text-ink-3">{{ t('landed.preview.failed') }}</p>
        <p v-else-if="data.rows.length === 0" class="text-ink-3" data-testid="material-shipments-none">{{ t('landed.material_panel.none') }}</p>
        <ul v-else class="flex flex-col divide-y divide-line">
            <li v-for="row in data.rows" :key="row.id" class="flex flex-wrap items-center justify-between gap-2 py-2" :data-testid="`material-shipment-${row.id}`">
                <Link :href="row.href" class="flex flex-col text-start">
                    <span class="type-body font-medium text-ink">{{ row.reference }}</span>
                    <bdi class="text-label text-ink-3">{{ row.shipment_date }}</bdi>
                </Link>
                <span class="flex items-center gap-2">
                    <template v-if="row.complete && row.delivered_unit_cost !== null">
                        <span class="type-body text-ink"><Num :value="row.delivered_unit_cost" :decimals="2" /> <span class="text-label text-ink-3">{{ t('landed.preview.per_kg') }}</span></span>
                        <ConfidenceBadge v-if="row.confidence" :confidence="row.confidence" />
                    </template>
                    <Badge v-else tone="warning">{{ t('landed.material_panel.incomplete') }}</Badge>
                </span>
            </li>
        </ul>
        <Link v-if="data && data.total > 0" :href="data.href" class="mt-3 inline-block text-primary underline-offset-2 hover:underline" data-testid="material-shipments-all">{{ t('landed.material_panel.all') }}</Link>
    </Card>
</template>
