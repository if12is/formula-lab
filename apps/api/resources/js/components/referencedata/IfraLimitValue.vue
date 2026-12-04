<script setup>
/**
 * What an IFRA standard says for one category, in one place for the table and the drawer: a number is "<n> %" of the finished product;
 * "No restriction", "See the note box" and "Prohibited" are words; a qualified cell shows the standard's own text; nothing stated is a dash.
 * A word is never turned into a number.
 *
 *   <IfraLimitValue :kind="limit.kind" :limit="limit.limit" :raw-text="limit.raw_text" />
 */
import { Badge } from '@kit';
import { useI18n } from '../../composables/useI18n';

defineProps({
    kind: { type: String, required: true },
    limit: { type: String, default: null },
    rawText: { type: String, default: null },
});

const { t } = useI18n();
</script>

<template>
    <span v-if="kind === 'limit'" class="whitespace-nowrap"><bdi dir="ltr" class="tnum font-semibold">{{ limit }}</bdi> <span class="text-ink-3">%</span></span>
    <Badge v-else-if="kind === 'no_restriction'" tone="success">{{ t('enums.ifra_limit_kind.no_restriction') }}</Badge>
    <Badge v-else-if="kind === 'see_notebox'" tone="warning">{{ t('reference_data.ifra.see_notebox_short') }}</Badge>
    <Badge v-else-if="kind === 'prohibited'" tone="danger">{{ t('enums.ifra_limit_kind.prohibited') }}</Badge>
    <bdi v-else-if="kind === 'qualified'" dir="ltr" class="tnum text-label text-ink-2">{{ rawText }}</bdi>
    <span v-else class="text-ink-3">—</span>
</template>
