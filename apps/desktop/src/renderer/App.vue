<script setup>
/** The shell: the kit's AppShell with the four destinations and the always-visible "works offline" badge. */
import { onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { AppShell, Badge, NavItem, SidebarSection } from '@kit';
import { useApi } from './composables/useApi';
import { useAppEvent } from './composables/useAppEvent';
import { useT } from './composables/useT';

const { t } = useT();
const { call } = useApi();
const route = useRoute();
const pending = ref(0);
const conflicts = ref(0);

async function refresh() {
    const status = await call('status');
    pending.value = status.pendingChanges;
    conflicts.value = status.openConflicts;
}

onMounted(refresh);
useAppEvent('syncChanged', refresh);
watch(() => route.fullPath, refresh);
</script>

<template>
    <AppShell :app-name="t('app.name')">
        <template #nav>
            <SidebarSection>
                <NavItem href="/" icon="ph:house" :label="t('nav.overview')" exact />
                <NavItem href="/materials" icon="ph:flask" :label="t('nav.materials')" />
                <NavItem href="/formulas" icon="ph:list-checks" :label="t('nav.formulas')" :badge="pending || null" />
                <NavItem href="/conflicts" icon="ph:git-merge" :label="t('nav.conflicts')" :badge="conflicts || null" badge-tone="alert" />
                <NavItem href="/updates" icon="ph:arrow-circle-up" :label="t('nav.updates')" />
            </SidebarSection>
        </template>
        <template #topbar-end>
            <Badge tone="success" dot data-testid="offline-badge">{{ t('app.offline_badge') }}</Badge>
        </template>
        <RouterView />
    </AppShell>
</template>
