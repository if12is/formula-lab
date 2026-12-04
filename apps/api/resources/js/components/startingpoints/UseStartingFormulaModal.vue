<script setup>
/**
 * Starts a DRAFT formula from a suggested starting formula. The person names it and picks one of their own materials for each role
 * (searchable). A role left without a material is not a line and not a zero: the draft is created without it and the editor says
 * which roles are still missing. The shares come from the source and are not editable here; they are edited in the formula editor.
 *
 *   <UseStartingFormulaModal v-model:open="open" :formula="formula" :urls="urls" />
 */
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Alert, Button, FormField, Input, Modal } from '@kit';
import { useI18n } from '../../composables/useI18n';
import EntitySelect from '../form/EntitySelect.vue';
import SourceBadge from './SourceBadge.vue';

const props = defineProps({
    formula: { type: Object, default: null },
    urls: { type: Object, required: true },
});

const open = defineModel('open', { type: Boolean, default: false });
const { t } = useI18n();

const blankMap = () => Object.fromEntries((props.formula?.lines ?? []).map((line) => [line.role, null]));
const form = useForm({ code: '', name: '', map: blankMap() });

watch(open, (isOpen) => {
    if (isOpen) {
        form.reset();
        form.clearErrors();
        form.map = blankMap();
    }
});

const unmapped = computed(() => Object.values(form.map).filter((id) => !id).length);

function submit() {
    form.post(props.formula.use_url, { preserveScroll: true });
}
</script>

<template>
    <Modal v-model:open="open" :title="t('starting_points.use.title')" :description="t('starting_points.use.description')" size="lg">
        <form v-if="formula" id="use-starting-form" class="flex flex-col gap-4" novalidate data-testid="use-starting-form" @submit.prevent="submit">
            <Alert tone="warning" icon="ph:flask">{{ t('starting_points.suggestion_notice') }}</Alert>
            <Alert v-if="form.errors.starting_formula" tone="danger" icon="ph:warning" data-testid="use-starting-error">{{ form.errors.starting_formula }}</Alert>

            <p class="flex flex-wrap items-center gap-2 text-label text-ink-2">
                <span class="font-semibold text-ink">{{ formula.name }}</span>
                <SourceBadge :source="formula.source" :confidence="formula.confidence" compact />
            </p>

            <div class="grid gap-4 sm:grid-cols-2">
                <FormField :label="t('starting_points.use.code')" :error="form.errors.code" required>
                    <Input v-model="form.code" ltr maxlength="50" data-testid="use-starting-code" />
                </FormField>
                <FormField :label="t('starting_points.use.name')" :error="form.errors.name" required>
                    <Input v-model="form.name" maxlength="255" data-testid="use-starting-name" />
                </FormField>
            </div>

            <ul class="flex flex-col gap-3">
                <li v-for="line in formula.lines" :key="line.role" class="rounded-md border border-line p-3" :data-testid="`use-starting-line-${line.role}`">
                    <div class="grid gap-3 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                        <EntitySelect
                            v-model="form.map[line.role]"
                            label-key="starting_points.use.material"
                            :label-params="{ role: t(`families.roles.${line.role}`) }"
                            hint-key="starting_points.use.material_hint"
                            :search-url="urls.materials"
                            :error="form.errors[`map.${line.role}`]"
                        />
                        <p class="self-end pb-2 text-label text-ink-2">
                            <span v-if="line.percent !== null">{{ t('starting_points.use.suggested_share') }} <bdi dir="ltr" class="tnum font-semibold">{{ line.percent }} %</bdi></span>
                            <span v-else class="text-ink-3">{{ t('starting_points.use.no_share') }}</span>
                        </p>
                    </div>
                </li>
            </ul>

            <Alert v-if="unmapped > 0" tone="info" icon="ph:info" data-testid="use-starting-unmapped">{{ t('starting_points.use.unmapped_notice', { count: unmapped }) }}</Alert>
        </form>
        <template #footer>
            <Button variant="ghost" @click="open = false">{{ t('starting_points.use.cancel') }}</Button>
            <Button type="submit" form="use-starting-form" :loading="form.processing" icon="ph:flask" data-testid="use-starting-submit">{{ t('starting_points.use.submit') }}</Button>
        </template>
    </Modal>
</template>
