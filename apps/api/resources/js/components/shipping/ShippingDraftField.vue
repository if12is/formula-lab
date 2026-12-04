<script setup>
/**
 * One field of the draft shipment beside what the document says (P-12): the input the person edits (the default slot) and, under it, the line the
 * model read it from, the model's own reading confidence and what the checks found. A value the checks emptied shows what the model said, struck
 * out of the form: the person types it from the original. Used for the header, every material line and every charge, so the evidence reads the same everywhere.
 *
 *   <ShippingDraftField :field="line.fields.quantity" :label="t('ship_docs.review.quantity')" :error="errors['lines.0.quantity']" :issue-labels="issueLabels"><Input v-model="row.quantity" /></ShippingDraftField>
 */
import { computed } from 'vue';
import { Badge, FormField } from '@kit';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    field: { type: Object, required: true },
    label: { type: String, required: true },
    error: { type: String, default: null },
    required: { type: Boolean, default: false },
    hint: { type: String, default: null },
    /** { issueCode: { label, blocking } } from the server (the issue enum's labels). */
    issueLabels: { type: Object, required: true },
});

const { t } = useI18n();
const READING_TONES = { high: 'success', medium: 'warning', low: 'danger' };
const issues = computed(() => props.field.issues.map((code) => ({ code, ...(props.issueLabels[code] ?? { label: code, blocking: true }) })));
const emptied = computed(() => props.field.value === null);
</script>

<template>
    <div class="flex flex-col gap-2" :data-empty="emptied ? 'true' : 'false'">
        <FormField :label="label" :hint="hint" :error="error" :required="required">
            <slot />
        </FormField>
        <div class="flex flex-col gap-1" data-testid="draft-evidence">
            <blockquote v-if="field.quote" class="rounded-md border-s-2 border-line bg-surface-2 px-3 py-1 text-label text-ink-2" data-testid="draft-quote">
                <bdi dir="auto" class="whitespace-pre-wrap">{{ field.quote }}</bdi>
                <span v-if="field.page" class="ms-2 text-ink-3">{{ t('ship_docs.review.page', { page: field.page }) }}</span>
            </blockquote>
            <p v-else class="text-label text-ink-3" data-testid="draft-no-quote">{{ t('ship_docs.review.no_quote') }}</p>
            <p v-if="emptied && field.asPrinted" class="text-label text-ink-2" data-testid="draft-printed">{{ t('ship_docs.review.printed', { value: field.asPrinted }) }}</p>
            <div class="flex flex-wrap items-center gap-1">
                <Badge v-if="field.asPrinted !== null || field.quote" size="sm" :tone="READING_TONES[field.readingConfidence]" :title="t('ship_docs.review.reading_hint')">{{ t('ship_docs.review.reading', { level: t(`coa.enums.reading_confidence.${field.readingConfidence}`) }) }}</Badge>
                <Badge v-for="issue in issues" :key="issue.code" size="sm" :tone="issue.blocking ? 'danger' : 'warning'" :icon="issue.blocking ? 'ph:warning' : 'ph:info'" :title="t(`ship_docs.issue.${issue.code}`)">{{ issue.label }}</Badge>
            </div>
        </div>
    </div>
</template>
