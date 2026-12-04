<script setup>
/** The quality report of one import in a drawer (E-11): counts, the change since the previous import, empty fields, conflicts with stored data, gaps and the new / changed / removed names. */
import { computed } from 'vue';
import { Alert, Badge, DescriptionList, Drawer } from '@kit';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    item: { type: Object, default: null },
});

const open = defineModel('open', { type: Boolean, default: false });
const { t } = useI18n();

const quality = computed(() => props.item?.quality ?? null);
const facts = computed(() => (props.item === null ? [] : [
    { term: t('reference_data.quality.columns.dataset'), value: props.item.label },
    { term: t('reference_data.source.version'), value: props.item.version ?? '—' },
    { term: t('reference_data.source.retrieved_on'), value: props.item.retrieved_on, mono: true },
    { term: t('reference_data.quality.columns.counts'), value: t('reference_data.quality.counts', props.item.counts) },
    { term: t('reference_data.source.file'), value: `${props.item.file_name} · ${props.item.file_sha256.slice(0, 12)}…`, mono: true },
]));
const previousLine = computed(() => {
    const previous = quality.value?.previous;

    return previous ? t('reference_data.quality.previous', { date: previous.retrieved_at, rows: previous.rows_read, delta: `${previous.delta_rows_read > 0 ? '+' : ''}${previous.delta_rows_read}` }) : '';
});
const sections = ['new', 'changed', 'removed'];
</script>

<template>
    <Drawer v-model:open="open" :title="t('reference_data.quality.drawer_title')" :description="item?.label ?? ''" size="md">
        <div v-if="item" class="flex flex-col gap-4" data-testid="quality-drawer">
            <DescriptionList :items="facts" layout="rows" />

            <Alert v-if="quality === null" tone="info" icon="ph:info">{{ t('reference_data.quality.status_none') }}</Alert>
            <template v-else>
                <p class="text-ink-2" data-testid="quality-previous">
                    <template v-if="quality.previous">{{ previousLine }}</template>
                    <template v-else>{{ t('reference_data.quality.first_import') }}</template>
                </p>

                <section v-if="quality.nulls.length" class="flex flex-col gap-1">
                    <h3 class="type-h6 text-ink">{{ t('reference_data.quality.nulls') }}</h3>
                    <ul class="flex flex-col gap-1" data-testid="quality-nulls">
                        <li v-for="entry in quality.nulls" :key="entry.field" class="flex items-center justify-between gap-2 text-label">
                            <bdi dir="ltr" class="font-mono">{{ entry.field }}</bdi>
                            <Badge :tone="entry.null > 0 ? 'warning' : 'success'"><bdi dir="ltr" class="tnum">{{ t('reference_data.quality.null_line', { null: entry.null, total: entry.total }) }}</bdi></Badge>
                        </li>
                    </ul>
                </section>

                <section class="flex flex-col gap-1">
                    <h3 class="type-h6 text-ink">{{ t('reference_data.quality.conflict_list', { count: quality.conflicts.count }) }}</h3>
                    <Alert v-if="quality.conflicts.count === 0" tone="success" icon="ph:check-circle">{{ t('reference_data.quality.no_conflicts') }}</Alert>
                    <ul v-else class="flex flex-col gap-2" data-testid="quality-conflicts">
                        <li v-for="(conflict, index) in quality.conflicts.listed" :key="index" class="rounded-md border border-line p-2 text-label">
                            <span class="block font-semibold" dir="auto">{{ t(`reference_data.quality.conflict_kinds.${conflict.kind}`) }}</span>
                            <bdi dir="ltr" class="block font-mono">{{ conflict.label }}</bdi>
                            <span class="block text-ink-2" dir="auto">{{ conflict.detail }}</span>
                        </li>
                    </ul>
                    <p v-if="quality.conflicts.count > quality.conflicts.listed.length" class="text-label text-ink-3">{{ t('reference_data.quality.shown_of', { shown: quality.conflicts.listed.length, count: quality.conflicts.count }) }}</p>
                </section>
            </template>

            <section v-if="item.gaps.length" class="flex flex-col gap-1">
                <h3 class="type-h6 text-ink">{{ t('reference_data.quality.gaps') }}</h3>
                <ul class="flex flex-col gap-1" data-testid="quality-gaps">
                    <li v-for="gap in item.gaps" :key="gap.code" class="flex items-center justify-between gap-2 text-label">
                        <bdi dir="ltr" class="font-mono">{{ gap.code }}</bdi>
                        <Badge tone="neutral"><bdi dir="ltr" class="tnum">{{ gap.count }}</bdi></Badge>
                    </li>
                </ul>
            </section>

            <template v-for="section in sections" :key="section">
                <section v-if="item[section].count > 0" class="flex flex-col gap-1">
                    <h3 class="type-h6 text-ink">{{ t(`reference_data.quality.lists.${section}`) }} ({{ item[section].count }})</h3>
                    <ul class="flex flex-col gap-0.5 text-label text-ink-2">
                        <li v-for="name in item[section].listed" :key="name" dir="auto">{{ name }}</li>
                    </ul>
                    <p v-if="item[section].count > item[section].listed.length" class="text-label text-ink-3">{{ t('reference_data.quality.shown_of', { shown: item[section].listed.length, count: item[section].count }) }}</p>
                </section>
            </template>
        </div>
    </Drawer>
</template>
