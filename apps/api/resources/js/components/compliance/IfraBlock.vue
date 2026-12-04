<script setup>
/**
 * The IFRA check of a formula: each fragrance oil in it is held against ITS OWN IFRA certificate, for the product's IFRA
 * category (engine checkIfraCompliance, the same check for every category of the imported IFRA guidance). The category is saved
 * on the formula; it is typed or picked from the imported categories (a spelling like "Cat 5a" is read as 5A), and the category
 * the guidance gives the product's family is offered as a hint with its basis, never set by itself. The limits are the
 * material's `ifra_limit` values, each with a category and a source. No category, no certificate or no limit for the category
 * is UNKNOWN, never PASS.
 */
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { path } from '../../lib/routes';
import { Alert, Button, FormField, Typeahead } from '@kit';
import { isOfficialIfraCategory } from '@fl/engine';
import { useI18n } from '../../composables/useI18n';
import { reasonText } from '../../lib/compliance';
import ExplainableNum from '../explain/ExplainableNum.vue';
import StatusBadge from '../StatusBadge.vue';

const props = defineProps({
    formulaId: { type: String, required: true },
    savedCategory: { type: String, default: null },
    /** `{ categories: [{ code, description }], suggestion }` from the server (IfraCategoryHintService), or null. */
    hints: { type: Object, default: null },
    /** The result of evaluateIfra (lib/compliance.js): null when no fragrance oil is in the formula. */
    ifra: { type: Object, default: null },
    labelOf: { type: Function, required: true },
    entities: { type: Object, default: () => ({}) },
    sources: { type: Object, default: () => ({}) },
});

/** The category as typed, so the panel's overall status follows it before it is saved. */
const category = defineModel('category', { type: String, default: '' });
const { t, has } = useI18n();
const saving = ref(false);

watch(() => props.savedCategory, (value) => { category.value = value ?? ''; });

const categories = computed(() => props.hints?.categories ?? []);
const suggestion = computed(() => props.hints?.suggestion ?? null);
const typed = computed(() => category.value.trim());
/** Typed text that is not one of the imported categories: the limits of the standards can not be compared, and the check says so. */
const unrecognised = computed(() => typed.value !== '' && categories.value.length > 0 && !isOfficialIfraCategory(typed.value, categories.value.map((c) => c.code)));
const suggestedCode = computed(() => suggestion.value?.category ?? null);
const alreadyChosen = computed(() => suggestedCode.value !== null && isOfficialIfraCategory(typed.value, [suggestedCode.value]));

/** The picker's search: the imported categories whose code or guidance wording contains the text (all of them for an empty box). */
async function searchCategories(query) {
    const text = query.trim().toLowerCase();

    return categories.value
        .filter((c) => text === '' || c.code.toLowerCase().includes(text) || c.description.toLowerCase().includes(text))
        .map((c) => ({ value: c.code, label: c.code, description: c.description }));
}

const dirty = computed(() => category.value.trim() !== (props.savedCategory ?? ''));

function save() {
    router.put(path('formulas.ifra-category.update', props.formulaId), { ifra_category: category.value.trim() || null }, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => { saving.value = true; },
        onFinish: () => { saving.value = false; },
    });
}

const gapsOf = (result) => result.missing.map((gap) => reasonText(t, has, gap.reason));
const linkOf = (materialId) => path('materials.show', { material: materialId, tab: 'properties' });
</script>

<template>
    <div class="flex flex-col gap-3" data-testid="ifra-block">
        <div class="flex flex-wrap items-center gap-2">
            <h3 class="type-h6 text-ink">{{ t('compliance.ifra.title') }}</h3>
            <span v-if="ifra" class="ms-auto"><StatusBadge kind="check_status" :status="ifra.report.overall" data-testid="ifra-overall" /></span>
        </div>
        <p class="max-w-prose text-label text-ink-3">{{ t('compliance.ifra.description') }}</p>

        <div class="flex flex-wrap items-end gap-2">
            <FormField :label="t('compliance.ifra.category')" :hint="t('compliance.ifra.category_hint')" class="w-full sm:max-w-xs">
                <Typeahead v-model="category" :search="searchCategories" :min-length="0" maxlength="50" :placeholder="t('compliance.ifra.category_placeholder')" icon="ph:tag" dir="ltr" data-testid="ifra-category" />
            </FormField>
            <Button variant="secondary" icon="ph:floppy-disk" :disabled="!dirty" :loading="saving" data-testid="ifra-save" @click="save">{{ t('compliance.ifra.save') }}</Button>
        </div>

        <p v-if="unrecognised" class="max-w-prose text-label text-warning-ink" data-testid="ifra-unrecognised">{{ t('compliance.ifra.unrecognised', { category: typed }) }}</p>

        <div v-if="suggestion" class="flex max-w-prose flex-col gap-1 rounded-lg border border-line bg-surface-2 px-3 py-2 text-label text-ink-2" data-testid="ifra-suggestion" :data-basis="suggestion.basis">
            <p>
                {{ t(`compliance.ifra.suggestion.${suggestion.basis}`, { category: suggestedCode ?? '' }) }}
                <bdi v-if="suggestedCode" dir="ltr" class="font-semibold text-ink">{{ suggestedCode }}</bdi>
            </p>
            <p v-if="suggestion.candidates.length">{{ t('compliance.ifra.suggestion.others', { categories: suggestion.candidates.join(t('compliance.ifra.suggestion.separator')) }) }}</p>
            <p v-if="suggestion.registry_category && !suggestion.agrees_with_registry" data-testid="ifra-suggestion-disagrees">{{ t('compliance.ifra.suggestion.registry', { category: suggestion.registry_category }) }}</p>
            <div v-if="suggestedCode && !alreadyChosen">
                <Button variant="ghost" size="sm" icon="ph:arrow-line-up" data-testid="ifra-use-suggestion" @click="category = suggestedCode">{{ t('compliance.ifra.suggestion.use', { category: suggestedCode }) }}</Button>
            </div>
        </div>

        <Alert v-if="!ifra" tone="info" icon="ph:info" data-testid="ifra-none">{{ t('compliance.ifra.no_fragrance') }}</Alert>
        <ul v-else class="flex flex-col divide-y divide-line rounded-lg border border-line">
            <li v-for="result in ifra.report.results" :key="result.materialId" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-3 py-2" :data-ifra-result="result.materialId" :data-status="result.status">
                <span class="min-w-40 flex-1 font-semibold text-ink">{{ labelOf(result.materialId) }}</span>
                <StatusBadge kind="check_status" :status="result.status" />
                <span v-if="result.check?.limitPct" class="flex items-baseline gap-1 text-label text-ink-2" data-testid="ifra-value">
                    <ExplainableNum :traced="result.check.limitPct" :label="t('compliance.ifra.limit')" :entities="entities" :sources="sources" /> %
                    <span class="text-ink-3">{{ t('compliance.ifra.limit') }}</span>
                </span>
                <span v-if="result.check?.marginPct" class="flex items-baseline gap-1 text-label text-ink-2" data-testid="ifra-margin">
                    <ExplainableNum :traced="result.check.marginPct" :label="t('compliance.ifra.margin')" :entities="entities" :sources="sources" /> %
                    <span class="text-ink-3">{{ t('compliance.ifra.margin') }}</span>
                </span>
                <span v-if="result.missing.length" class="flex min-w-0 basis-full flex-wrap items-baseline gap-x-2 text-label text-ink-2" data-testid="ifra-gaps">
                    <span>{{ gapsOf(result).join(' ') }}</span>
                    <a :href="linkOf(result.materialId)" class="text-primary-ink underline underline-offset-2">{{ t('compliance.ifra.fill_limits') }}</a>
                </span>
            </li>
        </ul>
    </div>
</template>
