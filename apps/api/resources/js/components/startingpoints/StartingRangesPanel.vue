<script setup>
/**
 * The sourced ranges of a formula's family, as hints beside the editor: for each role the range, with the material class where the source
 * names one, the source and its confidence. A role of the family's template with no sourced range says "no sourced range yet". Shown
 * collapsed so it does not crowd the lines; a formula that started from a suggestion says so. Hints only: nothing here limits the lines.
 *
 *   <StartingRangesPanel :starting-points="startingPoints" />
 */
import { computed, ref } from 'vue';
import { Alert, Badge, Button, Card } from '@kit';
import RangeValue from './RangeValue.vue';
import SourceBadge from './SourceBadge.vue';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    startingPoints: { type: Object, required: true },
});

const { t } = useI18n();
const open = ref(false);
const rowCount = computed(() => props.startingPoints.roles.reduce((sum, group) => sum + group.rows.length, 0));
</script>

<template>
    <Card :title="t('starting_points.panel.title')" :description="t('starting_points.panel.description')" data-testid="starting-ranges-panel">
        <template #actions>
            <Button variant="secondary" size="sm" :icon="open ? 'ph:caret-up' : 'ph:caret-down'" data-testid="starting-ranges-toggle" :aria-expanded="open" @click="open = !open">
                {{ open ? t('starting_points.panel.hide') : t('starting_points.panel.show', { sourced: startingPoints.roles.length, none: startingPoints.no_sourced_range.length }) }}
            </Button>
        </template>

        <Alert v-if="startingPoints.origin" tone="info" icon="ph:seal-warning" class="mb-3" data-testid="starting-origin">
            {{ t('starting_points.panel.origin', { name: startingPoints.origin.name }) }}
            <SourceBadge :source="startingPoints.origin.source" :confidence="startingPoints.origin.confidence" compact />
        </Alert>

        <div v-if="open" class="flex flex-col gap-4">
            <p class="text-label text-ink-3">{{ t('starting_points.suggestion_notice') }}</p>

            <section v-for="group in startingPoints.roles" :key="group.role" :data-testid="`panel-role-${group.role}`">
                <h3 class="type-h6 mb-1 text-ink">{{ t(`families.roles.${group.role}`) }}</h3>
                <ul class="flex flex-col gap-2">
                    <li v-for="row in group.rows" :key="row.id" class="flex flex-wrap items-center justify-between gap-2 rounded-md border border-line p-2">
                        <span class="flex flex-col">
                            <span v-if="row.material_class" dir="auto" class="text-label font-semibold text-ink-2">{{ row.material_class }}</span>
                            <span class="text-label text-ink-3">{{ t(`starting_points.contexts.${row.context}`) }}</span>
                        </span>
                        <RangeValue :min="row.min" :typical="row.typical" :max="row.max" :basis="row.basis" />
                        <SourceBadge :source="row.source" :confidence="row.confidence" compact />
                    </li>
                </ul>
            </section>

            <section v-if="startingPoints.no_sourced_range.length" data-testid="panel-no-range">
                <h3 class="type-h6 mb-1 text-ink">{{ t('starting_points.panel.no_range_title') }}</h3>
                <ul class="flex flex-wrap gap-2">
                    <li v-for="role in startingPoints.no_sourced_range" :key="role"><Badge tone="neutral">{{ t(`families.roles.${role}`) }}: {{ t('starting_points.no_sourced_range') }}</Badge></li>
                </ul>
            </section>

            <p v-if="rowCount === 0 && startingPoints.no_sourced_range.length === 0" class="text-label text-ink-3">{{ t('starting_points.panel.none') }}</p>
        </div>
    </Card>
</template>
