<script setup>
/** Marks one flagged change of a watched page as read (X-02, X-03): who and when are recorded with an optional note; nothing is imported or applied. */
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Alert, Button, Drawer, FormField, Textarea } from '@kit';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    row: { type: Object, default: null },
    lines: { type: Array, default: () => [] },
});

const open = defineModel('open', { type: Boolean, default: false });
const { t } = useI18n();
const form = useForm({ note: '' });

watch(() => props.row?.id, () => {
    form.reset();
    form.clearErrors();
});

function submit() {
    form.post(props.row.acknowledge_url, { preserveScroll: true, onSuccess: () => { open.value = false; } });
}
</script>

<template>
    <Drawer v-model:open="open" :title="t('reference_data.watch.acknowledge')" :description="row?.source_label ?? ''" size="md">
        <div v-if="row" class="flex flex-col gap-4" data-testid="watch-panel">
            <Alert tone="warning" icon="ph:arrows-clockwise" :title="row.outcome_label">
                <ul><li v-for="line in lines" :key="line" dir="auto">{{ line }}</li></ul>
                <p v-if="row.url" class="mt-1"><bdi dir="ltr" class="break-all">{{ row.url }}</bdi></p>
            </Alert>
            <Alert tone="info" icon="ph:info">{{ t('reference_data.watch.acknowledge_help') }}</Alert>
            <form class="flex flex-col gap-3" novalidate @submit.prevent="submit">
                <FormField :label="t('reference_data.watch.acknowledge_note')" :error="form.errors.note">
                    <Textarea v-model="form.note" :rows="3" data-testid="watch-note" />
                </FormField>
            </form>
        </div>
        <template #footer>
            <Button variant="ghost" @click="open = false">{{ t('reference_data.watch.close') }}</Button>
            <Button icon="ph:check" :loading="form.processing" :disabled="form.processing" data-testid="watch-confirm" @click="submit">{{ t('reference_data.watch.acknowledge') }}</Button>
        </template>
    </Drawer>
</template>
