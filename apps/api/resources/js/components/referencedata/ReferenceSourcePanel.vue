<script setup>
/**
 * Where the rows of a reference screen came from, for every screen of the reference data: the latest import of each dataset (document
 * version, the day it was read, the file's SHA-256, what it changed), the confidence, and the licence and attribution note read from the
 * publisher. A dataset never imported says how to import it; nothing is shown as if it had been read.
 */
import { Alert, Badge, Card, DescriptionList } from '@kit';
import ConfidenceBadge from '../materials/ConfidenceBadge.vue';
import { useI18n } from '../../composables/useI18n';

defineProps({
    sources: { type: Array, required: true },
    licence: { type: Object, required: true },
    importCommand: { type: String, required: true },
});

const { t } = useI18n();
</script>

<template>
    <Card :title="t('reference_data.source.title')" :description="t('reference_data.source.description')" data-testid="reference-source">
        <div class="flex flex-col gap-4">
            <Alert v-if="sources.length === 0" tone="warning" icon="ph:cloud-slash" data-testid="not-imported">
                {{ t('reference_data.source.not_imported') }} <bdi dir="ltr" class="font-mono">{{ importCommand }}</bdi>
            </Alert>

            <DescriptionList
                v-for="source in sources"
                :key="source.dataset"
                layout="rows"
                :data-testid="`source-${source.dataset}`"
                :items="[
                    { term: t('reference_data.source.dataset'), value: source.label },
                    { term: t('reference_data.source.version'), value: source.version ?? '—' },
                    { term: t('reference_data.source.retrieved_on'), value: source.retrieved_on, mono: true },
                    { term: t('reference_data.source.rows'), key: 'rows' },
                    { term: t('reference_data.source.file'), key: 'file' },
                    { term: t('reference_data.source.confidence'), key: 'confidence' },
                    { term: t('reference_data.source.origin'), key: 'origin' },
                ]"
            >
                <template #rows>
                    <bdi dir="ltr" class="tnum">{{ source.rows_read }}</bdi>
                    <span class="text-ink-3"> · {{ t('reference_data.source.changes', { new: source.rows_new, changed: source.rows_changed, removed: source.rows_removed }) }}</span>
                </template>
                <template #file><bdi dir="ltr" class="font-mono text-label" :title="source.file_sha256">{{ t('reference_data.source.file_hash', { name: source.file_name, sha: `${source.file_sha256.slice(0, 12)}…` }) }}</bdi></template>
                <template #confidence><ConfidenceBadge :confidence="source.confidence" /></template>
                <template #origin>
                    <a v-if="source.url" :href="source.url" target="_blank" rel="noopener noreferrer" class="break-all text-primary-ink underline underline-offset-2" data-testid="source-url"><bdi dir="ltr">{{ source.url }}</bdi></a>
                    <Badge v-else-if="source.from_local_file" tone="warning">{{ t('reference_data.source.local_file') }}</Badge>
                </template>
            </DescriptionList>

            <section class="flex flex-col gap-1" data-testid="licence-note">
                <h3 class="type-h6 text-ink">{{ t('reference_data.licence.title') }}</h3>
                <p dir="auto" class="text-ink-2">{{ licence.attribution }}</p>
                <p dir="ltr" class="text-label text-ink-3">{{ licence.statement }}</p>
                <Alert :tone="licence.verified ? 'success' : 'warning'" :icon="licence.verified ? 'ph:seal-check' : 'ph:warning'" data-testid="licence-status">
                    {{ licence.verified ? t('reference_data.licence.verified') : t('reference_data.licence.not_verified') }}
                </Alert>
            </section>
        </div>
    </Card>
</template>
