<script setup>
/** The ingredient lines of a draft: material (searchable), percent as decimal text, q.s. flag, phase. Validation is the data layer's job (it answers with a code). */
import { Button, Checkbox, Combobox, IconButton, Input } from '@kit';
import { useT } from '../composables/useT';

defineProps({ materials: { type: Array, required: true } });
const lines = defineModel({ type: Array, required: true });
const { t } = useT();

const add = () => lines.value.push({ trade_material_id: null, percent_ww: '', is_qs: false, phase: '' });
const remove = (index) => lines.value.splice(index, 1);
</script>

<template>
    <div class="flex flex-col gap-3" data-testid="lines-editor">
        <div v-for="(line, index) in lines" :key="index" class="grid items-end gap-3 sm:grid-cols-[2fr_1fr_auto_1fr_auto]" :data-testid="`line-${index}`">
            <Combobox v-model="line.trade_material_id" :options="materials" :placeholder="t('form.pick_material')" :aria-label="t('formula.lines.material')" />
            <Input v-model="line.percent_ww" dir="ltr" inputmode="decimal" :disabled="line.is_qs" :aria-label="t('formula.lines.percent')" :placeholder="t('formula.lines.percent')" />
            <Checkbox v-model="line.is_qs" :label="t('formula.lines.qs')" />
            <Input v-model="line.phase" :aria-label="t('formula.lines.phase')" :placeholder="t('formula.lines.phase')" />
            <IconButton icon="ph:trash" :label="t('common.remove')" @click="remove(index)" />
        </div>
        <Button variant="secondary" size="sm" class="self-start" icon="ph:plus" data-testid="add-line" @click="add">{{ t('formula.lines.add') }}</Button>
    </div>
</template>
