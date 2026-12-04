<script setup>
/** The "what it does" cards: one per real capability (config/landing.php), the unbuilt ones tagged "coming soon". Text from lang, icons from config/landing.js. */
import { Badge, Card, IconTile } from '@kit';
import { featureIcons } from '../../config/landing';
import { useI18n } from '../../composables/useI18n';

defineProps({ features: { type: Array, required: true } });

const { t } = useI18n();
</script>

<template>
    <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" data-testid="landing-features">
        <li v-for="feature in features" :key="feature.key" :data-feature="feature.key" :data-status="feature.status">
            <Card class="h-full">
                <div class="flex flex-col gap-3">
                    <div class="flex items-center justify-between gap-2">
                        <IconTile :icon="featureIcons[feature.key]" :tone="feature.status === 'available' ? 'accent' : 'warning'" />
                        <Badge :tone="feature.status === 'available' ? 'success' : 'warning'" size="sm">{{ t(`landing.features.status.${feature.status}`) }}</Badge>
                    </div>
                    <h3 class="type-h5 text-ink">{{ t(`landing.features.items.${feature.key}.title`) }}</h3>
                    <p class="text-ink-2">{{ t(`landing.features.items.${feature.key}.body`) }}</p>
                </div>
            </Card>
        </li>
    </ul>
</template>
