<script setup>
/**
 * Users (U-01): the owner's screen. The list has the shared filters (search, role, status, last sign-in, sort, page, all in the URL); a new account and
 * a role change or disable are dialogs. The four roles and what each may open are listed under the table, from the same lang file the server uses.
 * Disabling the last active owner or demoting them is refused by the server with a message.
 */
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { Badge, Button, Card, DataTable, EmptyState, IconButton, PageHeader, Pagination } from '@kit';
import ListFilters from '../../components/list/ListFilters.vue';
import UserChangeModal from '../../components/users/UserChangeModal.vue';
import UserFormModal from '../../components/users/UserFormModal.vue';
import { useDateTime } from '../../composables/useDateTime';
import { useI18n } from '../../composables/useI18n';
import { useListQuery } from '../../composables/useListQuery';
import { path } from '../../lib/routes';

const props = defineProps({
    list: { type: Object, required: true },
    roleOptions: { type: Array, required: true },
    currentUserId: { type: Number, default: null },
    passwordMinLength: { type: Number, required: true },
    urls: { type: Object, required: true },
});

const { t } = useI18n();
const { when } = useDateTime();
const query = useListQuery(props.list.schema);

const formOpen = ref(false);
const changeOpen = ref(false);
const changeMode = ref('role');
const changing = ref(null);

const columns = computed(() => [
    { key: 'name', label: t('users.columns.name'), sortable: true },
    { key: 'email', label: t('users.columns.email'), sortable: true, hideBelow: 'sm' },
    { key: 'role', label: t('users.columns.role'), sortable: true },
    { key: 'status', label: t('users.columns.status'), hideBelow: 'md' },
    { key: 'last_login_at', label: t('users.columns.last_login_at'), sortable: true, hideBelow: 'lg' },
    { key: 'actions', label: t('users.columns.actions'), align: 'end' },
]);

const filtered = computed(() => query.activeCount.value > 0);

function change(row, mode) {
    changing.value = row;
    changeMode.value = mode;
    changeOpen.value = true;
}

function enable(row) {
    router.post(path('users.enable', row.id), {}, { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('users.title')" />
    <div class="kit-page is-full" data-testid="users-page">
        <PageHeader :title="t('users.title')" :description="t('users.description')">
            <template #actions>
                <Button icon="ph:plus" data-testid="add-user" @click="formOpen = true">{{ t('users.add') }}</Button>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-4">
            <ListFilters :query="query" />

            <DataTable
                :columns="columns"
                :rows="list.rows"
                row-key="id"
                :mobile-columns="['name', 'role', 'actions']"
                v-model:sort="query.sort.value"
                :busy="query.busy.value"
                :title="t('users.title')"
                :count="list.meta.total"
            >
                <template #cell-name="{ row }">
                    <span class="flex flex-col" :data-user="row.email">
                        <span class="font-semibold text-ink">{{ row.name }} <Badge v-if="row.id === currentUserId" tone="info" size="sm">{{ t('users.you') }}</Badge></span>
                        <bdi dir="ltr" class="text-label text-ink-3 sm:hidden">{{ row.email }}</bdi>
                    </span>
                </template>
                <template #cell-email="{ row }"><bdi dir="ltr">{{ row.email }}</bdi></template>
                <template #cell-role="{ row }"><Badge :tone="row.role === 'owner' ? 'accent' : 'neutral'" data-testid="user-role-badge">{{ row.role ? t(`enums.role.${row.role}`) : '—' }}</Badge></template>
                <template #cell-status="{ row }"><Badge :tone="row.disabled ? 'danger' : 'success'">{{ t(row.disabled ? 'users.status.disabled' : 'users.status.active') }}</Badge></template>
                <template #cell-last_login_at="{ row }">
                    <bdi v-if="row.last_login_at" class="tnum">{{ when(row.last_login_at) }}</bdi>
                    <span v-else class="text-ink-3">{{ t('users.never_signed_in') }}</span>
                </template>
                <template #cell-actions="{ row }">
                    <span class="flex items-center justify-end gap-1">
                        <IconButton icon="ph:identification-badge" variant="ghost" size="sm" :label="t('users.actions.change_role')" data-testid="change-role-button" @click="change(row, 'role')" />
                        <IconButton v-if="row.disabled" icon="ph:user-check" variant="ghost" size="sm" :label="t('users.actions.enable')" data-testid="enable-user" @click="enable(row)" />
                        <IconButton v-else-if="row.id !== currentUserId" icon="ph:user-minus" variant="ghost" size="sm" :label="t('users.actions.disable')" data-testid="disable-user" @click="change(row, 'disable')" />
                    </span>
                </template>
                <template #empty>
                    <EmptyState
                        compact
                        :icon="filtered ? 'ph:funnel-x' : 'ph:users'"
                        :title="filtered ? t('filters.filtered_empty_title') : t('users.empty_title')"
                        :description="filtered ? t('filters.filtered_empty_description') : t('users.empty_description')"
                    >
                        <template #actions>
                            <Button v-if="filtered" variant="secondary" icon="ph:funnel-x" @click="query.clear()">{{ t('filters.clear_all') }}</Button>
                            <Button v-else icon="ph:plus" @click="formOpen = true">{{ t('users.add') }}</Button>
                        </template>
                    </EmptyState>
                </template>
            </DataTable>

            <Pagination
                v-model:page="query.page.value"
                v-model:per-page="query.per.value"
                :total="list.meta.total"
                :per-page-options="list.schema.perPageOptions"
            />

            <Card :title="t('users.roles_title')">
                <ul class="grid gap-3 sm:grid-cols-2" data-testid="role-guide">
                    <li v-for="role in roleOptions" :key="role.value" class="flex flex-col gap-1 rounded-lg border border-line p-3" :data-role="role.value">
                        <span class="font-semibold text-ink">{{ role.label }}</span>
                        <span class="text-label text-ink-3">{{ t(`access.roles.${role.value}`) }}</span>
                    </li>
                </ul>
            </Card>
        </div>

        <UserFormModal v-model:open="formOpen" :role-options="roleOptions" :password-min-length="passwordMinLength" :urls="urls" />
        <UserChangeModal v-model:open="changeOpen" :mode="changeMode" :user="changing" :role-options="roleOptions" />
    </div>
</template>
