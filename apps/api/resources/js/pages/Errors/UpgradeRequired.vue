<script setup>
/** W-01/U-09: a screen whose feature the installed license does not carry. The server says which feature, the lowest plan that has it and the license status. */
import { Head } from '@inertiajs/vue3';
import { Button, Card, DescriptionList, PageHeader } from '@kit';
import { computed } from 'vue';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    message: { type: String, required: true },
    feature: { type: Object, required: true },
    requiredPlan: { type: Object, default: null },
    currentPlan: { type: Object, required: true },
    licenseStatus: { type: String, required: true },
    urls: { type: Object, required: true },
});

const { t } = useI18n();

const facts = computed(() => [
    { term: t('license.upgrade.feature'), value: props.feature.label },
    { term: t('license.upgrade.required_plan'), value: props.requiredPlan?.label ?? t('license.upgrade.no_plan') },
    { term: t('license.upgrade.current_plan'), value: props.currentPlan.label },
    { term: t('license.upgrade.license_status'), value: props.licenseStatus },
]);
</script>

<template>
    <Head :title="t('license.upgrade.title')" />
    <div class="kit-page is-narrow" data-testid="upgrade-required" :data-feature="feature.key">
        <PageHeader :title="t('license.upgrade.title')" :description="message" />
        <Card>
            <div class="flex flex-col gap-4">
                <DescriptionList :items="facts" :columns="1" />
                <p class="text-label text-ink-3">{{ t('license.upgrade.contact') }}</p>
                <div class="flex flex-wrap gap-2">
                    <Button :href="urls.license" icon="ph:seal-check">{{ t('license.upgrade.view_license') }}</Button>
                    <Button variant="secondary" :href="urls.home" icon="ph:squares-four">{{ t('common.back_home') }}</Button>
                </div>
            </div>
        </Card>
    </div>
</template>
