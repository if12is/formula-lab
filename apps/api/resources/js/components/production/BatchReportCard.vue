<script setup>
/**
 * F-12: the signed report of the batch. A closed batch can have it issued (a gap in the calculation stops it unless a flagged draft is asked
 * for); every issued report is listed with its hash and opens its own page, where it prints and verifies. Shown only to a person who sees both
 * the recipe and the costs, since the report carries both.
 */
import { router } from '@inertiajs/vue3';
import { Alert, Badge, Button, Card, EmptyState } from '@kit';
import { useDateTime } from '../../composables/useDateTime';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    batchReport: { type: Object, required: true },
});

const { t } = useI18n();
const { when } = useDateTime();

function issue(allowDraft) {
    router.post(props.batchReport.urls.issue, { allow_draft: allowDraft }, { preserveScroll: true });
}
</script>

<template>
    <Card :title="t('production.report.card_title')" :description="t('production.report.card_description')" data-testid="batch-report-card">
        <Alert v-if="!batchReport.can_issue" tone="info" icon="ph:lock-simple" data-testid="report-open-batch">{{ t('production.report.open_batch_note') }}</Alert>
        <div v-else class="flex flex-wrap gap-2">
            <Button icon="ph:seal-check" data-testid="report-issue" @click="issue(false)">{{ t('production.report.issue') }}</Button>
            <Button variant="secondary" icon="ph:note-pencil" data-testid="report-issue-draft" @click="issue(true)">{{ t('production.report.issue_draft') }}</Button>
        </div>
        <ul v-if="batchReport.issued.length" class="mt-3 flex flex-col gap-2" data-testid="report-list">
            <li v-for="row in batchReport.issued" :key="row.id" class="flex flex-wrap items-center gap-2" :data-report="row.id">
                <Badge :tone="row.draft ? 'warning' : 'success'" size="sm">{{ t(row.draft ? 'production.report.draft' : 'production.report.signed') }}</Badge>
                <Button :href="row.href" variant="link" size="sm"><bdi dir="ltr" class="font-mono">{{ row.hash.slice(0, 16) }}…</bdi></Button>
                <span class="text-label text-ink-3">{{ when(row.issued_at) }}<template v-if="row.issued_by"> · {{ row.issued_by }}</template></span>
            </li>
        </ul>
        <EmptyState v-else-if="batchReport.can_issue" variant="dashed" icon="ph:seal-check" :title="t('production.report.none')" class="mt-3" />
    </Card>
</template>
