<script setup>
/**
 * One data-quality finding in a drawer: what the engine compared (with each figure and its source), the proposed change in words, and the
 * decision. Accepting applies the proposed change through the material services; rejecting leaves the data. Both need a reason, which is
 * recorded with who and when. A decided finding shows its decision instead of the form.
 */
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Alert, Button, DescriptionList, Drawer, FormField, Textarea } from '@kit';
import ConfidenceBadge from '../materials/ConfidenceBadge.vue';
import StatusBadge from '../StatusBadge.vue';
import { useDateTime } from '../../composables/useDateTime';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    finding: { type: Object, default: null },
    decideUrls: { type: Function, required: true },
});

const open = defineModel('open', { type: Boolean, default: false });
const { t } = useI18n();
const { when } = useDateTime();

const form = useForm({ reason: '' });
const pending = ref(null);

watch(() => props.finding?.id, () => {
    form.reset();
    form.clearErrors();
});

const decided = computed(() => props.finding?.decision ?? null);
const decidable = computed(() => props.finding !== null && decided.value === null && props.finding.status === 'open');
const acceptLabel = computed(() => (props.finding?.fix ? t('data_qa.panel.accept') : t('data_qa.panel.accept_acknowledge')));
const facts = computed(() => Object.entries(props.finding?.facts ?? {}).map(([key, value]) => ({
    term: t(`data_qa.panel.fact.${key}`),
    value: factValue(key, value),
    mono: value !== null && /^-?\d+(\.\d+)?$/.test(value),
})));

function factValue(key, value) {
    if (value === null) {
        return '—';
    }
    if (key === 'complete') {
        return value === 'true' ? t('data_qa.panel.yes') : t('data_qa.panel.no');
    }

    return key === 'side' ? t(`data_qa.sides.${value}`) : value;
}

function decide(kind) {
    pending.value = kind;
    form.post(props.decideUrls(props.finding)[kind], {
        preserveScroll: true,
        onSuccess: () => { open.value = false; },
        onFinish: () => { pending.value = null; },
    });
}
</script>

<template>
    <Drawer v-model:open="open" :title="t('data_qa.panel.title')" :description="finding ? t(`enums.data_qa_check.${finding.check}`) : ''" size="md">
        <div v-if="finding" class="flex flex-col gap-4" data-testid="data-qa-panel">
            <div class="flex flex-wrap items-center gap-2">
                <StatusBadge kind="data_qa_severity" :status="finding.severity" />
                <StatusBadge kind="data_qa_finding_status" :status="finding.status" />
                <a :href="finding.material_href" class="type-label font-semibold text-primary hover:underline" data-testid="data-qa-material-link">
                    {{ t('data_qa.panel.open_material') }}: {{ finding.material_name }}
                </a>
            </div>

            <section class="flex flex-col gap-1">
                <h3 class="type-h6 text-ink">{{ t('data_qa.panel.what') }}</h3>
                <p class="type-body text-ink-2" dir="auto" data-testid="data-qa-explanation">{{ finding.explanation }}</p>
            </section>

            <section class="flex flex-col gap-1">
                <h3 class="type-h6 text-ink">{{ t('data_qa.panel.figures') }}</h3>
                <DescriptionList :items="facts" layout="rows" />
            </section>

            <section v-if="finding.refs.some((ref) => ref.confidence)" class="flex flex-col gap-1">
                <h3 class="type-h6 text-ink">{{ t('data_qa.panel.sources') }}</h3>
                <ul class="flex flex-wrap gap-2">
                    <li v-for="ref in finding.refs.filter((r) => r.confidence)" :key="ref.id"><ConfidenceBadge :confidence="ref.confidence" /></li>
                </ul>
            </section>

            <Alert tone="info" icon="ph:wrench" :title="t('data_qa.panel.proposal')" data-testid="data-qa-proposal">
                {{ finding.fix ? finding.fix.text : t('data_qa.fix.none') }}
            </Alert>

            <Alert v-if="decided" :tone="decided.kind === 'accept' ? 'success' : 'neutral'" icon="ph:stamp" :title="t('data_qa.panel.decision')" data-testid="data-qa-decision">
                <p class="font-semibold">{{ t(`enums.data_qa_decision_kind.${decided.kind}`) }} · {{ t('data_qa.panel.decided_by', { who: decided.by ?? t('data_qa.panel.no_user') }) }} · <bdi class="tnum">{{ when(decided.at) }}</bdi></p>
                <p dir="auto">{{ decided.reason }}</p>
                <p class="text-ink-3">{{ decided.applied ? t('data_qa.panel.applied') : t('data_qa.panel.not_applied') }}</p>
            </Alert>

            <form v-if="decidable" id="data-qa-decide" class="flex flex-col gap-3" novalidate @submit.prevent>
                <FormField :label="t('data_qa.panel.reason')" :hint="t('data_qa.panel.reason_hint')" :error="form.errors.reason" required>
                    <Textarea v-model="form.reason" :rows="3" data-testid="data-qa-reason" />
                </FormField>
            </form>
        </div>

        <template #footer>
            <Button variant="ghost" @click="open = false">{{ t('data_qa.panel.close') }}</Button>
            <template v-if="decidable">
                <Button variant="secondary" icon="ph:x" :loading="pending === 'reject'" :disabled="form.processing || form.reason.trim() === ''" data-testid="data-qa-reject" @click="decide('reject')">{{ t('data_qa.panel.reject') }}</Button>
                <Button icon="ph:check" :loading="pending === 'accept'" :disabled="form.processing || form.reason.trim() === ''" data-testid="data-qa-accept" @click="decide('accept')">{{ acceptLabel }}</Button>
            </template>
        </template>
    </Drawer>
</template>
