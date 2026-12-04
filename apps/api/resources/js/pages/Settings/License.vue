<script setup>
/**
 * Settings > License (U-09, W-01): the status of the installed license (verified offline on the server), its plan, customer, device and
 * dates, whether plan enforcement is on, and the feature matrix. Read only: the license file is installed on the server. Plan prices are an
 * owner-delegated proposal (config/plans.php), shown excluding VAT; what an annual payment saves is computed on the server (PlanPricing),
 * never here. A missing price or trial shows "not decided", never 0; the price block follows the price field group (U-07).
 * The feature matrix is a fixed config-defined table (about a dozen rows), not a growing list, so it has no filters.
 */
import { computed } from 'vue';
import { usePage, Head } from '@inertiajs/vue3';
import { Alert, Badge, Card, DataTable, DescriptionList, PageHeader } from '@kit';
import Num from '../../components/Num.vue';
import { useDateTime } from '../../composables/useDateTime';
import { useI18n } from '../../composables/useI18n';

const props = defineProps({
    enforced: { type: Boolean, required: true },
    status: { type: Object, required: true },
    license: { type: Object, default: null },
    effective: { type: Object, required: true },
    features: { type: Array, required: true },
    plans: { type: Array, required: true },
    pricing: { type: Object, required: true },
    plannedOffers: { type: Array, required: true },
    installedPath: { type: String, required: true },
});

const { t } = useI18n();
const { when } = useDateTime();
const seesPrice = computed(() => usePage().props.fieldAudience?.sees_price !== false);

const details = computed(() => (props.license === null ? [] : [
    { term: t('license.screen.tenant'), value: props.license.tenant },
    { term: t('license.screen.plan'), value: props.license.plan_label },
    { term: t('license.screen.issued_at'), value: when(props.license.issued_at) },
    { term: t('license.screen.expires_at'), value: when(props.license.expires_at) },
    { term: t('license.screen.device'), value: props.license.device ?? t('license.screen.device_any'), mono: props.license.device !== null },
]));

/** A plan whose every price is the decimal string "0" is shown once as "Free", not once per billing period. */
const isFree = (plan) => plan.price_options.every((option) => option.amount === '0');
const optionsOf = (plan) => (isFree(plan) ? plan.price_options.slice(0, 1) : plan.price_options);

const columns = computed(() => [
    { key: 'feature', label: t('license.screen.columns.feature') },
    { key: 'minimum_plan', label: t('license.screen.columns.minimum_plan'), hideBelow: 'sm' },
    { key: 'included', label: t('license.screen.columns.included') },
]);
</script>

<template>
    <Head :title="t('license.page_title')" />
    <div class="kit-page is-full" data-testid="license-page" :data-status="status.value">
        <PageHeader :title="t('license.title')" :description="t('license.description')" />

        <div class="flex flex-col gap-4">
            <Alert :tone="status.valid ? 'success' : 'warning'" :icon="status.valid ? 'ph:seal-check' : 'ph:warning'" :title="status.label" data-testid="license-status">
                {{ enforced ? t('license.screen.enforced_on') : t('license.screen.enforced_off') }}
                <template v-if="!effective.from_license"> {{ t('license.screen.effective_fallback', { plan: effective.plan_label }) }}</template>
            </Alert>

            <Card :title="t('license.screen.details_title')">
                <DescriptionList v-if="license" :items="details" :columns="2" data-testid="license-details" />
                <p v-else class="text-ink-2" data-testid="license-none">{{ t('license.screen.no_license') }}</p>
                <p class="mt-3 text-label text-ink-3">
                    {{ t('license.screen.effective_plan') }}: <strong class="text-ink" data-testid="effective-plan">{{ effective.plan_label }}</strong>
                    · <bdi dir="ltr" class="font-mono">{{ installedPath }}</bdi>
                </p>
            </Card>

            <Card :title="t('license.screen.features_title')" :description="t('license.screen.features_description')">
                <DataTable :columns="columns" :rows="features" row-key="key" :mobile-columns="['feature', 'included']" :title="t('license.screen.features_title')" :count="features.length">
                    <template #cell-feature="{ row }">
                        <span class="flex flex-col" :data-feature="row.key">
                            <span class="font-semibold text-ink">{{ row.label }}</span>
                            <span v-if="!row.routes_mapped" class="text-label text-ink-3">{{ t('license.screen.no_screens_yet') }}</span>
                        </span>
                    </template>
                    <template #cell-minimum_plan="{ row }">{{ row.minimum_plan?.label ?? t('license.upgrade.no_plan') }}</template>
                    <template #cell-included="{ row }">
                        <Badge :tone="row.in_license ? 'success' : 'neutral'" :data-included="row.in_license">{{ row.in_license ? t('license.screen.included_yes') : t('license.screen.included_no') }}</Badge>
                    </template>
                </DataTable>
            </Card>

            <Card :title="t('license.screen.plans_title')" :description="t('license.screen.plans_description')">
                <ul class="grid gap-3 md:grid-cols-3" data-testid="plans">
                    <li v-for="plan in plans" :key="plan.key" class="flex flex-col gap-2 rounded-lg border border-line p-3" :data-plan="plan.key">
                        <span class="font-semibold text-ink">{{ plan.label }}</span>
                        <ul v-if="seesPrice" class="flex flex-col gap-1" data-testid="plan-price">
                            <li v-for="option in optionsOf(plan)" :key="option.period" class="flex flex-col text-label text-ink-3" :data-period="option.period">
                                <span class="flex flex-wrap items-center gap-1">
                                    <template v-if="option.amount === null"><Num :value="null" reason-key="license.screen.price_undecided" /> {{ t('license.screen.price_undecided') }}</template>
                                    <span v-else-if="isFree(plan)" class="font-semibold text-ink">{{ t('license.screen.price_free') }}</span>
                                    <template v-else>
                                        <span class="font-semibold text-ink"><Num :value="option.amount" /></span>
                                        {{ pricing.currency }} · {{ t('license.screen.per_period') }} {{ option.label }}
                                    </template>
                                </span>
                                <span v-if="option.saving" class="flex flex-wrap items-center gap-1" data-testid="plan-saving">
                                    {{ t('license.screen.saving_label') }}:
                                    <Num :value="option.saving.saving" /> {{ pricing.currency }} ·
                                    <Num :value="option.saving.saving_percent"><template #suffix>%</template></Num>
                                </span>
                            </li>
                        </ul>
                        <span class="flex flex-wrap items-center gap-1 text-label text-ink-3" data-testid="plan-trial">
                            {{ t('license.screen.trial') }}:
                            <template v-if="!plan.trial_applies">{{ t('license.screen.trial_none') }}</template>
                            <template v-else-if="plan.trial_days === null"><Num :value="null" reason-key="license.screen.trial_undecided" /> {{ t('license.screen.trial_undecided') }}</template>
                            <template v-else><Num :value="plan.trial_days" :decimals="0" /> {{ t('license.screen.trial_unit') }}</template>
                        </span>
                        <ul class="flex flex-wrap gap-1">
                            <li v-for="feature in plan.features" :key="feature"><Badge tone="neutral">{{ feature }}</Badge></li>
                        </ul>
                    </li>
                </ul>
                <div v-if="seesPrice" class="mt-3 flex flex-col gap-1 text-label text-ink-3" data-testid="pricing-notes">
                    <p data-testid="vat-note">{{ t('license.screen.vat_note', { currency: pricing.currency }) }}</p>
                    <p v-if="pricing.first_year_lock" data-testid="first-year-lock">{{ t('license.screen.first_year_lock') }}</p>
                    <p data-testid="review-date">{{ t('license.screen.review_date') }}: <template v-if="pricing.review_date === null">{{ t('license.screen.review_date_undecided') }}</template><bdi v-else dir="ltr">{{ pricing.review_date }}</bdi></p>
                    <p v-for="offer in plannedOffers" :key="offer.key" data-testid="planned-offer" :data-offer="offer.key"><strong class="text-ink">{{ offer.label }}</strong>: {{ t('license.screen.offer_not_on_sale') }}</p>
                </div>
            </Card>
        </div>
    </div>
</template>
