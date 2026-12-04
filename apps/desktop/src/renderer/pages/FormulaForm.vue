<script setup>
/**
 * A new formula (version 1 draft) or a new draft version of an existing one. Saved on this device and queued for the next sync; the
 * data layer validates and answers with a code (translated by useT), the server re-checks everything when the change arrives.
 */
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { Button, Card, FormField, Input, PageHeader, Select, toast } from '@kit';
import LinesEditor from '../components/LinesEditor.vue';
import { useApi } from '../composables/useApi';
import { useT } from '../composables/useT';

const props = defineProps({ mode: { type: String, required: true }, id: { type: String, default: null } });
const { t } = useT();
const { call } = useApi();
const router = useRouter();

const materials = ref([]);
const types = ref([]);
const formula = ref(null);
const form = ref({ code: '', name: '', product_type: '', tier: '', reason: '' });
const lines = ref([{ trade_material_id: null, percent_ww: '', is_qs: false, phase: '' }]);
const saving = ref(false);

onMounted(async () => {
    materials.value = (await call('materials', '')).filter((m) => m.status === 'active').map((m) => ({ value: m.id, label: m.trade_name }));
    types.value = [...new Set((await call('formulas', '')).map((f) => f.product_type))].sort();
    if (props.mode === 'version') {
        const detail = await call('formula', props.id);
        formula.value = detail.formula;
        lines.value = detail.versions[0].lines.map((l) => ({ trade_material_id: l.trade_material_id, percent_ww: l.percent_ww ?? '', is_qs: l.is_qs, phase: l.phase ?? '' }));
    }
});

const title = computed(() => (props.mode === 'new' ? t('form.new_title') : t('form.version_title', { code: formula.value?.code ?? '' })));
const tiers = computed(() => ['', 'economy', 'mid', 'premium'].map((value) => ({ value, label: t(value === '' ? 'form.tier.none' : `form.tier.${value}`) })));
const cleaned = () => lines.value.map((l) => ({ trade_material_id: l.trade_material_id, percent_ww: l.is_qs || l.percent_ww === '' ? null : l.percent_ww, is_qs: l.is_qs, phase: l.phase === '' ? null : l.phase }));

async function save() {
    saving.value = true;
    try {
        if (props.mode === 'new') {
            const { formulaId } = await call('createFormula', { code: form.value.code, name: form.value.name, product_type: form.value.product_type, tier: form.value.tier || null, lines: cleaned() });
            toast.success(t('form.saved'));
            router.push(`/formulas/${formulaId}`);
        } else {
            await call('addDraftVersion', props.id, cleaned(), form.value.reason);
            toast.success(t('form.saved'));
            router.push(`/formulas/${props.id}`);
        }
    } catch {
        // useApi already showed the translated reason
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <div class="kit-page is-narrow">
        <PageHeader :title="title" />
        <div class="flex flex-col gap-6">
            <Card v-if="mode === 'new'">
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField :label="t('form.code')" required><Input v-model="form.code" dir="ltr" data-testid="code" /></FormField>
                    <FormField :label="t('form.name')" required><Input v-model="form.name" data-testid="name" /></FormField>
                    <FormField :label="t('form.product_type')" :hint="t('form.product_type_hint')" required>
                        <Input v-model="form.product_type" dir="ltr" list="product-types" data-testid="product-type" />
                        <datalist id="product-types"><option v-for="type in types" :key="type" :value="type" /></datalist>
                    </FormField>
                    <FormField :label="t('form.tier')"><Select v-model="form.tier" :options="tiers" /></FormField>
                </div>
            </Card>
            <Card v-else>
                <FormField :label="t('formula.reason')" required><Input v-model="form.reason" data-testid="reason" /></FormField>
            </Card>
            <Card :title="t('formula.lines')"><LinesEditor v-model="lines" :materials="materials" /></Card>
            <Button class="self-start" icon="ph:floppy-disk" :loading="saving" data-testid="save" @click="save">{{ mode === 'new' ? t('form.create') : t('common.save') }}</Button>
        </div>
    </div>
</template>
