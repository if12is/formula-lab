<script setup>
/**
 * The persistent layout for every page: the kit's AppShell with the navigation from config/navigation.js (one definition: a sidebar or the top bar, the kit decides),
 * breadcrumbs derived from it, and the theme, language and user controls in the topbar. Pages render
 * only their own `<div class="kit-page">`.
 */
import { computed, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { AppShell, Breadcrumbs, DropdownItem, DropdownLabel, DropdownSeparator, IconButton, LocaleSwitcher, NavItem, SidebarSection, UserMenu, toast } from '@kit';
import { useI18n } from '../composables/useI18n';
import AssistantPanel from '../components/assistant/AssistantPanel.vue';
import DisplayCurrencyMenu from '../components/currency/DisplayCurrencyMenu.vue';
import { findNavigationItem, homeItem, navigation, navigationItems } from '../config/navigation';

const page = usePage();
const { t, locale } = useI18n();

const locales = computed(() => page.props.locale.supported);

const user = computed(() => page.props.auth?.user ?? null);

// U-07: a destination that exists only to show a field group the role was not sent (`requires`) is not offered; U-01: nor is an area the role may not open
// (`area`). Both only tidy the menu: the server answers 403 for the screen anyway.
const visibleNavigation = computed(() => navigation
    .map((group) => ({
        ...group,
        items: group.items.filter((item) => (!item.requires || page.props.fieldAudience?.[`sees_${item.requires}`] !== false)
            && (!item.area || page.props.auth?.areas?.view?.includes(item.area))),
    }))
    .filter((group) => group.items.length > 0));

// The assistant is off unless the server says so (production default); its panel is mounted once here for every page.
const assistantEnabled = computed(() => page.props.assistant?.enabled === true);
const assistantOpen = ref(false);

const crumbs = computed(() => {
    const current = findNavigationItem(page.url);

    if (!current || current.id === homeItem.id) {
        return [{ label: t(homeItem.labelKey), icon: homeItem.icon }];
    }

    const parent = navigationItems.find((item) => item.id === current.parentId);

    return [
        { label: t(homeItem.labelKey), icon: homeItem.icon, href: homeItem.href },
        ...(parent ? [{ label: t(parent.labelKey), href: parent.href }] : []),
        { label: t(current.labelKey) },
    ];
});

// Server flash messages ({ success, error, warning }) arrive already translated; each one becomes a kit toast. Every delivery carries a new `flash.id` (the same
// message twice in a row is still a change), and the toast id is the message itself: a message that is already on screen is refreshed in place, not stacked.
watch(
    () => page.props.flash,
    (flash) => {
        for (const type of ['success', 'error', 'warning']) {
            if (flash?.[type]) {
                toast[type](flash[type], { id: `${type}:${flash[type]}` });
            }
        }
    },
    { immediate: true },
);

function signOut() {
    router.post('/logout');
}

function switchLocale(code) {
    if (code !== locale.value) {
        router.put('/settings/locale', { locale: code }, { preserveState: true, preserveScroll: true, showProgress: false });
    }
}
</script>

<template>
    <AppShell :app-name="t('app.name')">
        <template #nav>
            <SidebarSection v-for="group in visibleNavigation" :key="group.id" :label="group.labelKey ? t(group.labelKey) : undefined">
                <NavItem
                    v-for="item in group.items"
                    :key="item.id"
                    :href="item.href"
                    :icon="item.icon"
                    :label="t(item.labelKey)"
                    :exact="item.exact"
                />
            </SidebarSection>
        </template>

        <template #topbar-start><Breadcrumbs :items="crumbs" /></template>

        <template #topbar-end>
            <IconButton v-if="assistantEnabled" icon="ph:sparkle" :label="t('assistant_ui.panel.open')" data-testid="assistant-open" @click="assistantOpen = true" />
            <LocaleSwitcher :model-value="locale" :locales="locales" compact @update:model-value="switchLocale" />
        </template>

        <!-- The display currency is one more section of the kit's Display menu. -->
        <template #theme-extra><DisplayCurrencyMenu /></template>

        <template #user>
            <UserMenu v-if="user" :name="user.name" :email="user.role_label" data-testid="user-menu">
                <DropdownLabel><bdi dir="ltr" data-testid="user-menu-email">{{ user.email }}</bdi></DropdownLabel>
                <DropdownItem icon="ph:gear" href="/settings">{{ t('nav.user.profile') }}</DropdownItem>
                <DropdownItem icon="ph:shield-check" href="/account/security" data-testid="user-menu-security">{{ t('nav.user.security') }}</DropdownItem>
                <DropdownItem icon="ph:scroll" href="/terms">{{ t('nav.terms') }}</DropdownItem>
                <DropdownSeparator />
                <DropdownItem icon="ph:sign-out" data-testid="sign-out" @select="signOut">{{ t('access.menu.sign_out') }}</DropdownItem>
            </UserMenu>
        </template>

        <slot />

        <AssistantPanel v-if="assistantEnabled" v-model:open="assistantOpen" />
    </AppShell>
</template>
