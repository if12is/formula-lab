<script setup>
/**
 * Open Beauty Facts products sold in Egypt (E-09): one row per product with its ingredients in the order the pack prints them (the number is the
 * position). Market analysis only: the notice above the table says it is not a compliance source. Each row links to its product page.
 */
import { computed } from 'vue';
import { Badge, DataTable, EmptyState } from '@kit';
import ConfidenceBadge from '../materials/ConfidenceBadge.vue';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    list: { type: Object, required: true },
    query: { type: Object, required: true },
    importCommand: { type: String, required: true },
});

const { t } = useI18n();
const filtered = computed(() => props.query.activeCount.value > 0);
const columns = computed(() => [
    { key: 'code', label: t('reference_data.obf.columns.code'), hideBelow: 'lg' },
    { key: 'name', label: t('reference_data.obf.columns.name'), sortable: true },
    { key: 'brand', label: t('reference_data.obf.columns.brand'), sortable: true, hideBelow: 'sm' },
    { key: 'category', label: t('reference_data.obf.columns.category'), hideBelow: 'xl' },
    { key: 'ingredients', label: t('reference_data.obf.columns.ingredients') },
    { key: 'source', label: t('reference_data.obf.columns.source'), hideBelow: 'md' },
    { key: 'confidence', label: t('reference_data.obf.columns.confidence'), hideBelow: 'xl' },
]);
const hidden = (row) => row.ingredient_count - row.ingredients.length;
</script>

<template>
    <div class="flex flex-col gap-2">
        <p class="text-label text-ink-3" data-testid="obf-position-hint">{{ t('reference_data.obf.position_hint') }}</p>
        <DataTable
            :columns="columns"
            :rows="list.rows"
            row-key="id"
            :mobile-columns="['name', 'ingredients']"
            v-model:sort="query.sort.value"
            :busy="query.busy.value"
            :title="t('reference_data.obf.title')"
            :count="list.meta.total"
            data-testid="obf-table"
        >
            <template #cell-code="{ row }"><bdi dir="ltr" class="font-mono text-label">{{ row.code }}</bdi></template>
            <template #cell-name="{ row }">
                <span class="font-semibold" dir="auto">{{ row.name ?? '—' }}</span>
                <Badge v-if="row.removed" tone="warning" class="ms-2">{{ t('reference_data.status.removed') }}</Badge>
            </template>
            <template #cell-brand="{ row }"><span dir="auto">{{ row.brand ?? '—' }}</span></template>
            <template #cell-category="{ row }"><span class="line-clamp-2" dir="auto">{{ row.category_label ?? '—' }}</span></template>
            <template #cell-ingredients="{ row }">
                <span v-if="row.ingredients.length === 0" class="text-ink-3">{{ t('reference_data.obf.no_ingredients') }}</span>
                <ol v-else class="flex flex-wrap gap-1" :title="row.ingredients_text ?? ''" data-testid="obf-ingredients">
                    <li v-for="ingredient in row.ingredients" :key="ingredient.position">
                        <Badge tone="neutral"><bdi dir="ltr" class="tnum text-ink-3">{{ ingredient.position }}</bdi> <span dir="auto">{{ ingredient.name }}</span></Badge>
                    </li>
                    <li v-if="hidden(row) > 0"><Badge tone="info"><bdi dir="ltr" class="tnum">{{ t('reference_data.obf.more', { count: hidden(row) }) }}</bdi></Badge></li>
                </ol>
            </template>
            <template #cell-source="{ row }">
                <a :href="row.source_url" target="_blank" rel="noopener noreferrer" class="text-primary-ink underline-offset-2 hover:underline" data-testid="obf-source-link">{{ t('reference_data.obf.source_link') }} · <bdi dir="ltr" class="tnum text-label">{{ row.retrieved_on }}</bdi></a>
            </template>
            <template #cell-confidence="{ row }"><ConfidenceBadge :confidence="row.confidence" /></template>
            <template #empty>
                <EmptyState
                    compact
                    :icon="filtered ? 'ph:funnel-x' : 'ph:storefront'"
                    :title="filtered ? t('filters.filtered_empty_title') : t('reference_data.obf.blocked_title')"
                    :description="filtered ? t('filters.filtered_empty_description') : `${t('reference_data.obf.blocked')} ${importCommand}`"
                />
            </template>
        </DataTable>
    </div>
</template>
