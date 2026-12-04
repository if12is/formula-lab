<script setup>
/**
 * One badge for the statuses a record can have (formula version, lab trial, trade material, rule set) and for an engine check's outcome, so the same word always
 * wears the same colour. Labels come from the enum lang files: enums.<kind>.<status>.
 *
 *   <StatusBadge kind="formula_status" :status="version.status" />
 */
import { computed } from 'vue';
import { Badge } from '@kit';
import { useI18n } from '../composables/useI18n';

const props = defineProps({
    kind: { type: String, required: true },
    status: { type: String, required: true },
});

const TONES = {
    formula_status: { draft: 'neutral', lab_testing: 'info', approved: 'success', rejected: 'danger' },
    lab_trial_status: { in_progress: 'info', completed: 'success' },
    production_order_status: { draft: 'neutral', approved: 'success', sent: 'info' },
    production_batch_status: { in_progress: 'info', completed: 'success' },
    trade_material_status: { draft: 'warning', active: 'success' },
    // The engine's check outcome (an IFRA limit, a compliance rule): UNKNOWN is never shown as a pass.
    // NOT_APPLICABLE: the rule's scope does not match this product, so it says nothing either way.
    check_status: { PASS: 'success', FAIL: 'danger', UNKNOWN: 'warning', NOT_APPLICABLE: 'neutral' },
    rule_set_status: { draft: 'warning', published: 'success' },
    // The EDA notification file (N-08): an undefined document list is a warning, never a pass.
    eda_item_status: { missing: 'warning', attached: 'success', not_applicable: 'neutral' },
    eda_readiness: { out_of_scope: 'neutral', items_not_sourced: 'warning', incomplete: 'info', ready: 'success' },
    // What Sanad answered for a message (finished good publish, production order stock effect); a stock state that needs a person is a warning, never a pass.
    sanad_delivery_status: { not_sent: 'neutral', queued: 'info', retrying: 'warning', applied: 'success', confirmed: 'success', partial: 'warning', failed: 'danger', needs_review: 'danger', conflict: 'warning' },
    // The data cleaning assistant (P-06): an error is a value that cannot be right; information is a check that could not run, never a violation.
    data_qa_severity: { error: 'danger', warning: 'warning', info: 'info' },
    data_qa_finding_status: { open: 'warning', accepted: 'success', rejected: 'neutral', resolved: 'neutral' },
    // Desktop sync (V-07): an open conflict waits for a person, so it is a warning; it is never shown as resolved until someone decided.
    sync_conflict_state: { open: 'warning', resolved: 'success' },
    price_list_sync_status: { draft: 'neutral', pending: 'info', applied: 'success', failed: 'danger', conflict: 'warning' },
};

const { t } = useI18n();
const tone = computed(() => TONES[props.kind]?.[props.status] ?? 'neutral');
</script>

<template>
    <Badge :tone="tone" dot>{{ t(`enums.${kind}.${status}`) }}</Badge>
</template>
