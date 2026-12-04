<script setup>
/**
 * One desktop sync conflict in a drawer: every record of the conflicting change next to the server's current row, the columns that differ marked,
 * then the decision. Keep the server's version (the device drops its change), keep the device's (applied through the same services as a push) or
 * merge by hand (the person writes the values). A reason is required and is recorded with who and when. A decided conflict shows its decision.
 * Columns the role may not see (U-07) arrive blank and the conflict cannot be decided by that role.
 */
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Alert, Button, Card, Drawer, FormField, Input, SegmentedControl, Textarea } from '@kit';
import StatusBadge from '../StatusBadge.vue';
import { useDateTime } from '../../composables/useDateTime';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    conflict: { type: Object, default: null },
    resolutions: { type: Array, required: true },
});

const open = defineModel('open', { type: Boolean, default: false });
const { t } = useI18n();
const { when } = useDateTime();

const form = useForm({ decision: 'keep_server', reason: '', merge: {} });
const pending = ref(false);

watch(() => props.conflict?.id, () => {
    form.reset();
    form.clearErrors();
    form.merge = { ...(props.conflict?.mergeable ?? {}) };
});

const decided = computed(() => props.conflict?.decision ?? null);
const decidable = computed(() => props.conflict?.decidable === true);
const mergeEntries = computed(() => Object.keys(props.conflict?.mergeable ?? {}));
const options = computed(() => props.resolutions.filter((option) => option.value !== 'merge' || mergeEntries.value.length > 0));
const hint = computed(() => t(`sync.panel.decision_hint.${form.decision}`));

function columnsOf(record) {
    return [...new Set([...Object.keys(record.local ?? {}), ...Object.keys(record.server ?? {})])].filter((column) => !['tenant_id', 'created_at', 'updated_at'].includes(column));
}

const CELL = 'break-words rounded px-1';
const CELL_CHANGED = 'bg-warning-soft text-ink';
const CELL_SAME = 'text-ink-2';

function cellClass(record, column) {
    return `${CELL} ${record.changed.includes(column) ? CELL_CHANGED : CELL_SAME}`;
}

function show(record, side, column) {
    const row = record[side];
    if (row === null) {
        return side === 'local' ? t('sync.panel.none_on_device') : t('sync.panel.none_on_server');
    }
    if (record.hidden.includes(column)) {
        return t('sync.panel.hidden');
    }

    return row[column] === null || row[column] === undefined ? '—' : String(row[column]);
}

function submit() {
    form.transform((data) => ({ ...data, merge: data.decision === 'merge' ? data.merge : undefined })).post(`/sync/conflicts/${props.conflict.id}/resolve`, {
        preserveScroll: true,
        onStart: () => { pending.value = true; },
        onSuccess: () => { open.value = false; },
        onFinish: () => { pending.value = false; },
    });
}
</script>

<template>
    <Drawer v-model:open="open" :title="t('sync.panel.title')" :description="conflict ? t(`enums.sync_conflict_reason.${conflict.reason}`) : ''" size="lg">
        <div v-if="conflict" class="flex flex-col gap-4" data-testid="sync-panel">
            <div class="flex flex-wrap items-center gap-2">
                <StatusBadge kind="sync_conflict_state" :status="conflict.state" />
                <span class="type-caption text-ink-3">{{ t('sync.panel.detected', { when: when(conflict.detected_at), device: conflict.device_id }) }}</span>
            </div>

            <Alert v-if="conflict.hidden_for_you" tone="warning" icon="ph:eye-slash" data-testid="sync-hidden-notice">{{ t('sync.panel.hidden_notice') }}</Alert>

            <section class="flex flex-col gap-3">
                <h3 class="type-h6 text-ink">{{ t('sync.panel.records') }}</h3>
                <Card v-for="record in conflict.records" :key="`${record.table}/${record.record_id}`" class="flex flex-col gap-2" :data-testid="`sync-record-${record.table}`">
                    <div class="flex flex-wrap items-center gap-2">
                        <strong class="text-ink">{{ t(`sync.tables.${record.table}`) }}</strong>
                        <span v-if="record.related" class="type-caption text-ink-3">{{ t('sync.panel.related') }}</span>
                        <span v-else-if="record.is_offender" class="type-caption text-warning-ink">{{ t('sync.panel.offender') }}</span>
                        <span v-if="record.op" class="type-caption text-ink-3">{{ record.op === 'delete' ? t('sync.panel.op_delete') : t('sync.panel.op_upsert') }}</span>
                    </div>
                    <div class="grid grid-cols-[minmax(6rem,1fr)_2fr_2fr] gap-x-3 gap-y-1 type-body-sm">
                        <span class="type-caption text-ink-3">{{ t('sync.panel.field') }}</span>
                        <span class="type-caption font-semibold text-ink-2">{{ t('sync.panel.device') }}</span>
                        <span class="type-caption font-semibold text-ink-2">{{ t('sync.panel.server') }}</span>
                        <template v-for="column in columnsOf(record)" :key="column">
                            <span class="text-ink-3">{{ t(`sync.fields.${column}`) }}</span>
                            <bdi dir="auto" :class="cellClass(record, column)" :data-changed="record.changed.includes(column)">{{ show(record, 'local', column) }}</bdi>
                            <bdi dir="auto" :class="cellClass(record, column)">{{ show(record, 'server', column) }}</bdi>
                        </template>
                    </div>
                </Card>
            </section>

            <Alert v-if="decided" tone="success" icon="ph:stamp" :title="t('sync.panel.decision_title')" data-testid="sync-decision">
                <p class="font-semibold">{{ t(`enums.sync_resolution.${decided.kind}`) }} · {{ t('sync.panel.decided_by', { who: decided.by ?? t('sync.panel.no_user') }) }} · <bdi class="tnum">{{ when(decided.at) }}</bdi></p>
                <p dir="auto">{{ decided.reason }}</p>
            </Alert>

            <form v-if="decidable" id="sync-decide" class="flex flex-col gap-3" novalidate @submit.prevent="submit">
                <h3 class="type-h6 text-ink">{{ t('sync.panel.choose') }}</h3>
                <SegmentedControl v-model="form.decision" :options="options" data-testid="sync-decision-choice" />
                <p class="type-caption text-ink-3" data-testid="sync-decision-hint">{{ hint }}</p>

                <div v-if="form.decision === 'merge'" class="flex flex-col gap-3" data-testid="sync-merge">
                    <h4 class="type-label font-semibold text-ink">{{ t('sync.panel.merge_title') }}</h4>
                    <FormField v-for="column in mergeEntries" :key="column" :label="t(`sync.fields.${column}`)" :error="form.errors[`merge.${column}`]">
                        <Input v-model="form.merge[column]" dir="auto" :data-testid="`sync-merge-${column}`" />
                    </FormField>
                </div>

                <FormField :label="t('sync.panel.reason')" :hint="t('sync.panel.reason_hint')" :error="form.errors.reason" required>
                    <Textarea v-model="form.reason" :rows="3" data-testid="sync-reason" />
                </FormField>
            </form>
        </div>

        <template #footer>
            <Button variant="ghost" @click="open = false">{{ t('sync.panel.close') }}</Button>
            <Button v-if="decidable" type="submit" form="sync-decide" icon="ph:check" :loading="pending" :disabled="form.processing || form.reason.trim() === ''" data-testid="sync-submit">{{ t('sync.panel.submit') }}</Button>
        </template>
    </Drawer>
</template>
