<script setup>
/**
 * "Us versus common alternatives". The other side is never named. Each row says what is verifiable: a price (ours from config/plans.php, theirs copied
 * from the research file, the gap computed on the server by PlanPricing), or a sentence with a mark (available / not available / coming soon / not
 * listed on their public pages). What they have and we lack is in the table too. The footnote carries the research date.
 */
import { Badge, DataTable, Icon } from '@kit';
import Num from '../Num.vue';
import { isolate, stateIcons } from '../../config/landing';
import { useI18n } from '../../composables/useI18n';

defineProps({
    rows: { type: Array, required: true },
    research: { type: Object, required: true },
});

const { t } = useI18n();

const columns = [
    { key: 'criterion', label: 'landing.compare.columns.criterion' },
    { key: 'ours', label: 'landing.compare.columns.ours' },
    { key: 'theirs', label: 'landing.compare.columns.theirs' },
];
const translated = (list) => list.map((column) => ({ ...column, label: t(column.label) }));

const rowText = (row, side) => t(`landing.compare.rows.${row.key}.${side}`, row.params);
/** The server sends a signed decimal string: a negative gap is "above", and its figures are printed without the sign. */
const gap = (below) => {
    const above = below.difference.startsWith('-');

    return {
        key: above ? 'above' : below.difference === '0' ? 'same' : 'below',
        difference: above ? below.difference.slice(1) : below.difference,
        percent: below.percent.startsWith('-') ? below.percent.slice(1) : below.percent,
    };
};
const markOf = (state) => stateIcons[state] ?? null;
</script>

<template>
    <div class="flex flex-col gap-3" data-testid="landing-comparison">
        <DataTable :columns="translated(columns)" :rows="rows" row-key="key" :mobile-columns="['criterion', 'ours', 'theirs']">
            <template #cell-criterion="{ row }">
                <span class="font-semibold text-ink">{{ t(`landing.compare.rows.${row.key}.label`) }}</span>
            </template>

            <template #cell-ours="{ row }">
                <div v-if="row.kind === 'price'" class="flex flex-col gap-1" :data-testid="`ours-${row.key}`">
                    <span class="text-label text-ink-3">{{ t(`landing.compare.price.ours_${row.key.replace('price_', '')}`, { plan: research.comparedPlan }) }}</span>
                    <span class="flex flex-wrap items-center gap-1 font-semibold text-ink"><Num :value="row.price.ours" /> {{ row.price.currency }}</span>
                    <Badge v-if="row.price.below" tone="success" size="sm" :data-testid="`gap-${row.key}`">
                        {{ t(`landing.compare.price.${gap(row.price.below).key}`, { difference: isolate(`${gap(row.price.below).difference} ${row.price.currency}`), percent: isolate(gap(row.price.below).percent) }) }}
                    </Badge>
                </div>
                <div v-else class="flex items-start gap-2" :data-state="row.ours_state">
                    <Icon v-if="markOf(row.ours_state)" :name="markOf(row.ours_state).icon" size="md" :class="['mt-0.5', markOf(row.ours_state).tone]" :label="t(`landing.compare.states.${row.ours_state}`)" />
                    <span class="text-ink-2">{{ rowText(row, 'ours') }}</span>
                </div>
            </template>

            <template #cell-theirs="{ row }">
                <div v-if="row.kind === 'price'" class="flex flex-col gap-1" :data-testid="`theirs-${row.key}`">
                    <span class="text-label text-ink-3">{{ t(`landing.compare.price.theirs_${row.key.replace('price_', '')}`) }}</span>
                    <span class="flex flex-wrap items-center gap-1 font-semibold text-ink"><Num :value="row.price.theirs" /> {{ row.price.currency }}</span>
                    <span class="text-label text-ink-3">{{ t(`landing.compare.rows.${row.key}.note`) }}</span>
                </div>
                <div v-else class="flex items-start gap-2" :data-state="row.theirs_state">
                    <Icon v-if="markOf(row.theirs_state)" :name="markOf(row.theirs_state).icon" size="md" :class="['mt-0.5', markOf(row.theirs_state).tone]" :label="t(`landing.compare.states.${row.theirs_state}`)" />
                    <span class="text-ink-2">{{ rowText(row, 'theirs') }}</span>
                </div>
            </template>
        </DataTable>

        <div class="flex flex-col gap-1 text-label text-ink-3" data-testid="landing-comparison-footnote">
            <p>{{ t('landing.compare.footnote', { date: isolate(research.date) }) }}</p>
            <p>{{ t('landing.compare.footnote_not_listed') }}</p>
            <p>{{ t('landing.compare.footnote_correct') }}</p>
        </div>
    </div>
</template>
