<script setup>
/** Conflicts between a local change and a server change. Both sides are shown; nothing is resolved without a click. */
import { onMounted, ref } from 'vue';
import { Button, Card, CodeBlock, EmptyState, PageHeader, toast } from '@kit';
import { useApi } from '../composables/useApi';
import { useT } from '../composables/useT';

const { t } = useT();
const { call } = useApi();
const items = ref(null);

const load = async () => { items.value = await call('conflicts'); };
onMounted(load);

async function resolve(item, choice) {
    await call('resolve', item.id, choice);
    toast.success(t('conflicts.resolved'));
    await load();
}
const show = (row) => JSON.stringify(row, null, 2);
</script>

<template>
    <div class="kit-page">
        <PageHeader :title="t('conflicts.title')" :description="t('conflicts.description')" />
        <EmptyState v-if="items && items.length === 0" icon="ph:check-circle" :title="t('conflicts.empty')" data-testid="no-conflicts" />
        <div v-else class="flex flex-col gap-6">
            <Card v-for="item in items ?? []" :key="item.id" :title="t('conflicts.record', { table: item.table_name, id: item.record_id })" :data-testid="`conflict-${item.id}`">
                <div class="grid gap-4 md:grid-cols-2">
                    <div><h3 class="mb-2 font-semibold">{{ t('conflicts.local') }}</h3><CodeBlock :code="item.local_payload ? show(item.local_payload) : t('common.none')" /></div>
                    <div><h3 class="mb-2 font-semibold">{{ t('conflicts.server') }}</h3><CodeBlock :code="item.server_row ? show(item.server_row) : t('conflicts.server_deleted')" /></div>
                </div>
                <template #footer>
                    <div class="flex gap-2">
                        <Button variant="secondary" data-testid="keep-server" @click="resolve(item, 'keep_server')">{{ t('conflicts.keep_server') }}</Button>
                        <Button data-testid="keep-local" @click="resolve(item, 'keep_local')">{{ t('conflicts.keep_local') }}</Button>
                    </div>
                </template>
            </Card>
        </div>
    </div>
</template>
