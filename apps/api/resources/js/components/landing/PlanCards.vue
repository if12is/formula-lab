<script setup>
/**
 * The plan cards. Prices arrive as exact decimal strings from config/plans.php (never typed or computed here); the saving of an annual payment comes
 * from the server (PlanPricing). A plan whose price is "0" reads "Free". The kit's PlanCard draws each card; its button goes to the contact channel.
 */
import { computed, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { PlanCard, SegmentedControl } from '@kit';
import { isolate } from '../../config/landing';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    plans: { type: Array, required: true },
    currency: { type: String, required: true },
});

const { t } = useI18n();
const period = ref('annual');
const href = computed(() => usePage().props.contact?.url ?? '#contact');

const periods = computed(() => [
    { value: 'monthly', label: t('landing.plans.monthly') },
    { value: 'annual', label: t('landing.plans.annual') },
]);

const price = (plan) => (plan.free ? t('landing.plans.free') : plan[period.value]);
const format = (value) => `${value} ${props.currency}`;
const describe = (plan) => (plan.trial_days === null ? t('landing.plans.no_trial') : t('landing.plans.trial', { days: plan.trial_days }));
const saving = (plan) => (period.value === 'annual' && plan.saving
    ? t('landing.plans.saving', { amount: isolate(`${plan.saving.saving} ${props.currency}`), percent: isolate(plan.saving.saving_percent) })
    : null);
const featureLines = (plan) => plan.features.map((feature) => ({
    label: feature.label,
    included: feature.included,
    hint: feature.included && feature.coming_soon ? t('landing.plans.feature_soon') : undefined,
}));
</script>

<template>
    <div class="flex flex-col gap-6" data-testid="landing-plans">
        <SegmentedControl v-model="period" :options="periods" :aria-label="t('landing.plans.period_label')" class="self-center" data-testid="landing-period" />
        <div class="grid gap-4 md:grid-cols-3">
            <div v-for="plan in plans" :key="plan.key" :data-plan="plan.key">
                <PlanCard
                    :name="plan.label"
                    :description="describe(plan)"
                    :price="price(plan)"
                    :format="plan.free ? null : format"
                    :period="plan.free ? null : period === 'annual' ? 'year' : 'month'"
                    :note="saving(plan) ?? undefined"
                    :features="featureLines(plan)"
                    :cta="t('landing.plans.cta')"
                    :href="href"
                    :recommended="plan.highlighted"
                    :recommended-label="t('landing.plans.recommended')"
                    :heading-level="3"
                />
            </div>
        </div>
    </div>
</template>
