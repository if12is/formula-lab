<script setup>
/**
 * The user's permission to use the network: ONE switch for the whole app (updates and sync share it in the main process), off at every launch.
 * Used on the sync card and the updates page so the rule has one control and one wording.
 */
import { Switch } from '@kit';
import { useApi } from '../composables/useApi';
import { useT } from '../composables/useT';

defineProps({ allowed: { type: Boolean, required: true } });
const emit = defineEmits(['changed']);
const { t } = useT();
const { call } = useApi();

async function set(value) {
    const { networkAllowed } = await call('networkSet', value);
    emit('changed', networkAllowed);
}
</script>

<template>
    <Switch :model-value="allowed" :label="t('network.allow')" :description="t('network.hint')" data-testid="network-switch" @update:model-value="set" />
</template>
