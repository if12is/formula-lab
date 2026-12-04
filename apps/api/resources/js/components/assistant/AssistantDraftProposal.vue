<script setup>
/**
 * P-07: the optimizer's draft the assistant proposes. It is never saved by the model: the person confirms here, and this posts only the inputs of the
 * run to the existing draft-save action (J-09), which recomputes everything on the server.
 */
import { nextTick, ref } from 'vue';
import { Alert, Button, DescriptionList } from '@kit';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    proposal: { type: Object, required: true },
    saveUrl: { type: String, default: '/tiers/versions' },
});

const { t } = useI18n();
const confirming = ref(false);
const saving = ref(false);
const saved = ref(null);
const failed = ref(false);
const card = ref(null);

/** The confirm step opens at the bottom of a scrolling conversation: bring its buttons into view. */
async function ask() {
    confirming.value = true;
    await nextTick();
    card.value?.scrollIntoView({ block: 'end', behavior: 'smooth' });
}

async function save() {
    saving.value = true;
    failed.value = false;

    try {
        const { proposal } = props;
        const response = await window.axios.post(props.saveUrl, {
            formula_id: proposal.formulaId,
            tier: proposal.tier,
            qs_material_id: proposal.qsMaterialId ?? null,
            target_per: proposal.targetPer,
            target_value: proposal.targetValue,
            reverse: proposal.reverse ?? {},
        }, { headers: { Accept: 'application/json' } });
        saved.value = response.data;
        confirming.value = false;
    } catch {
        failed.value = true;
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <section ref="card" class="flex flex-col gap-2 rounded-lg border border-line bg-surface-2 p-3" data-testid="assistant-proposal">
        <h3 class="type-label text-ink">{{ t('assistant_ui.proposal.title') }}</h3>
        <p class="type-caption text-ink-3">{{ t('assistant_ui.proposal.description') }}</p>
        <DescriptionList
            layout="rows"
            :items="[
                { term: t('assistant_ui.proposal.product'), value: proposal.formulaCode },
                { term: t('assistant_ui.proposal.tier'), value: t(`enums.product_tier.${proposal.tier}`) },
                { term: t('assistant_ui.proposal.cost'), value: `${proposal.costPerKg} ${t('assistant_ui.proposal.currency')}` },
            ]"
        />
        <Alert v-if="saved" tone="success" data-testid="assistant-proposal-saved">
            {{ t('assistant_ui.proposal.saved', { number: saved.number }) }}
            <a class="underline" :href="saved.url" data-testid="assistant-proposal-open">{{ t('assistant_ui.proposal.open') }}</a>
        </Alert>
        <template v-else>
            <Alert v-if="failed" tone="danger" data-testid="assistant-proposal-error">{{ t('assistant_ui.proposal.failed') }}</Alert>
            <Alert v-if="confirming" tone="warning" icon="ph:warning">{{ t('assistant_ui.proposal.confirm_text') }}</Alert>
            <div class="flex flex-wrap gap-2">
                <template v-if="confirming">
                    <Button size="sm" :loading="saving" data-testid="assistant-proposal-confirm" @click="save">{{ saving ? t('assistant_ui.proposal.saving') : t('assistant_ui.proposal.confirm') }}</Button>
                    <Button size="sm" variant="ghost" :disabled="saving" @click="confirming = false">{{ t('assistant_ui.proposal.cancel') }}</Button>
                </template>
                <Button v-else size="sm" icon="ph:floppy-disk" data-testid="assistant-proposal-save" @click="ask">{{ t('assistant_ui.proposal.save') }}</Button>
            </div>
        </template>
    </section>
</template>
