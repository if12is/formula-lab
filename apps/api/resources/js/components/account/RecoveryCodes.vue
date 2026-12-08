<script setup>
/** The one-time recovery codes, shown once after setup or regeneration, with a copy button. Codes are Latin text: set left to right inside the Arabic page. */
import { Alert, Button, CopyButton } from '@kit';
import { useI18n } from '../../composables/useI18n';

defineProps({
    codes: { type: Array, required: true },
});

const emit = defineEmits(['saved']);
const { t } = useI18n();
</script>

<template>
    <Alert tone="warning" icon="ph:key" :title="t('account.two_factor.recovery_title')" data-testid="recovery-codes">
        <p class="mb-3">{{ t('account.two_factor.recovery_description') }}</p>
        <ul class="mb-3 grid grid-cols-2 gap-2 font-mono text-sm" dir="ltr">
            <li v-for="code in codes" :key="code" class="rounded border border-line bg-surface px-3 py-1.5 text-center text-ink" data-testid="recovery-code">{{ code }}</li>
        </ul>
        <div class="flex flex-wrap items-center gap-2">
            <CopyButton :value="codes.join('\n')" data-testid="copy-recovery-codes">{{ t('account.two_factor.copy_codes') }}</CopyButton>
            <Button size="sm" variant="secondary" data-testid="recovery-saved" @click="emit('saved')">{{ t('account.two_factor.recovery_saved') }}</Button>
        </div>
    </Alert>
</template>
