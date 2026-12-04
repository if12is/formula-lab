<script setup>
/**
 * The public landing page (W-05, /welcome). Marketing, in the app's own look: hero, the problem, what the product really does (only what is built;
 * the rest is tagged "coming soon"), the plans (prices read from config/plans.php), and an honest comparison with common alternatives that never
 * names them. Open past the terms and plan gates. Arabic RTL by default, English too; every sentence is in lang/<locale>/landing.php.
 */
import { computed } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { Badge, Button, Card, GlowBackdrop, IconTile, LocaleSwitcher, Navbar, ThemeMenu } from '@kit';
import ComparisonTable from '../../components/landing/ComparisonTable.vue';
import ContactButton from '../../components/landing/ContactButton.vue';
import ContactNotice from '../../components/landing/ContactNotice.vue';
import FeatureGrid from '../../components/landing/FeatureGrid.vue';
import PlanCards from '../../components/landing/PlanCards.vue';
import { problemIcons, sections } from '../../config/landing';
import { useI18n } from '../../composables/useI18n';
import PublicLayout from '../../layouts/PublicLayout.vue';

defineOptions({ layout: PublicLayout });

defineProps({
    plans: { type: Array, required: true },
    pricing: { type: Object, required: true },
    plannedOffers: { type: Array, required: true },
    features: { type: Array, required: true },
    comparison: { type: Array, required: true },
    research: { type: Object, required: true },
    contact: { type: Object, default: null },
    urls: { type: Object, required: true },
});

const page = usePage();
const { t, locale } = useI18n();

const locales = computed(() => page.props.locale.supported);
const navItems = computed(() => sections.map((section) => ({ label: t(section.labelKey), href: `#${section.id}` })));
const problemKeys = ['spreadsheets', 'landed', 'compliance', 'ai_numbers'];
const heroPoints = ['deterministic', 'missing', 'sourced'];

function switchLocale(code) {
    if (code !== locale.value) {
        router.put('/settings/locale', { locale: code }, { preserveState: true, preserveScroll: true, showProgress: false });
    }
}
</script>

<template>
    <Head :title="t('landing.page_title')" />
    <div data-testid="landing-page">
        <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:m-2 focus:rounded-md focus:bg-surface focus:p-2">{{ t('landing.skip_to_content') }}</a>

        <Navbar sticky :items="navItems" :aria-label="t('landing.nav.label')" brand-href="/welcome">
            <template #actions>
                <LocaleSwitcher :model-value="locale" :locales="locales" compact @update:model-value="switchLocale" />
                <ThemeMenu :nav-layout="false" />
                <Button :href="urls.app" variant="secondary" size="sm" icon="ph:arrow-square-out" class="hidden sm:inline-flex" data-testid="landing-open-app">{{ t('landing.nav.open_app') }}</Button>
            </template>
        </Navbar>

        <main id="main">
            <section class="relative isolate overflow-hidden" data-testid="landing-hero">
                <GlowBackdrop grid />
                <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-16 sm:px-6 md:py-24">
                    <Badge tone="accent" class="self-start">{{ t('landing.hero.eyebrow') }}</Badge>
                    <h1 class="type-h1 max-w-3xl text-ink">{{ t('landing.hero.title') }}</h1>
                    <p class="max-w-3xl text-lg text-ink-2">{{ t('landing.hero.subtitle') }}</p>
                    <ul class="flex flex-col gap-2">
                        <li v-for="point in heroPoints" :key="point" class="flex items-start gap-2 text-ink-2">
                            <IconTile icon="ph:check" tone="success" size="sm" />
                            <span>{{ t(`landing.hero.points.${point}`) }}</span>
                        </li>
                    </ul>
                    <div class="flex flex-wrap items-center gap-3">
                        <ContactButton size="lg" fallback-href="#contact" />
                        <Button href="#features" variant="secondary" size="lg" icon="ph:arrow-down">{{ t('landing.hero.secondary') }}</Button>
                    </div>
                </div>
            </section>

            <section id="problem" class="mx-auto w-full max-w-6xl scroll-mt-20 px-4 py-12 sm:px-6" data-testid="landing-problem">
                <h2 class="type-h2 text-ink">{{ t('landing.problem.title') }}</h2>
                <p class="mt-2 max-w-3xl text-ink-2">{{ t('landing.problem.subtitle') }}</p>
                <ul class="mt-8 grid gap-4 sm:grid-cols-2">
                    <li v-for="key in problemKeys" :key="key">
                        <Card class="h-full">
                            <div class="flex items-start gap-3">
                                <IconTile :icon="problemIcons[key]" tone="danger" />
                                <div class="flex flex-col gap-1">
                                    <h3 class="type-h5 text-ink">{{ t(`landing.problem.items.${key}.title`) }}</h3>
                                    <p class="text-ink-2">{{ t(`landing.problem.items.${key}.body`) }}</p>
                                </div>
                            </div>
                        </Card>
                    </li>
                </ul>
            </section>

            <section id="features" class="mx-auto w-full max-w-6xl scroll-mt-20 px-4 py-12 sm:px-6" data-testid="landing-features-section">
                <h2 class="type-h2 text-ink">{{ t('landing.features.title') }}</h2>
                <p class="mt-2 max-w-3xl text-ink-2">{{ t('landing.features.subtitle') }}</p>
                <div class="mt-8"><FeatureGrid :features="features" /></div>
            </section>

            <section id="plans" class="mx-auto w-full max-w-6xl scroll-mt-20 px-4 py-12 sm:px-6" data-testid="landing-plans-section">
                <h2 class="type-h2 text-ink">{{ t('landing.plans.title') }}</h2>
                <p class="mt-2 max-w-3xl text-ink-2">{{ t('landing.plans.subtitle') }}</p>
                <div class="mt-8"><PlanCards :plans="plans" :currency="pricing.currency" /></div>
                <div class="mt-6 flex flex-col gap-1 text-label text-ink-3" data-testid="landing-pricing-notes">
                    <p>{{ t('landing.plans.vat_note', { currency: pricing.currency }) }}</p>
                    <p v-if="pricing.first_year_lock">{{ t('landing.plans.first_year_lock') }}</p>
                    <p>{{ t('landing.plans.price_proposal') }}</p>
                    <p v-for="offer in plannedOffers" :key="offer.key" :data-offer="offer.key">{{ t('landing.plans.offline_lifetime') }}</p>
                </div>
            </section>

            <section id="compare" class="mx-auto w-full max-w-6xl scroll-mt-20 px-4 py-12 sm:px-6" data-testid="landing-compare-section">
                <h2 class="type-h2 text-ink">{{ t('landing.compare.title') }}</h2>
                <p class="mt-2 max-w-3xl text-ink-2">{{ t('landing.compare.subtitle') }}</p>
                <div class="mt-8"><ComparisonTable :rows="comparison" :research="research" /></div>
            </section>

            <section id="contact" class="mx-auto w-full max-w-6xl scroll-mt-20 px-4 py-12 sm:px-6" data-testid="landing-closing">
                <Card variant="accent">
                    <div class="flex flex-col items-start gap-4">
                        <h2 class="type-h3 text-ink">{{ t('landing.closing.title') }}</h2>
                        <p class="max-w-2xl text-ink-2">{{ t('landing.closing.body') }}</p>
                        <ContactNotice class="w-full" />
                        <ContactButton size="lg" />
                    </div>
                </Card>
            </section>
        </main>

        <footer class="border-t border-line">
            <div class="mx-auto flex w-full max-w-6xl flex-col gap-3 px-4 py-8 text-label text-ink-3 sm:px-6">
                <nav class="flex flex-wrap gap-4" :aria-label="t('landing.nav.label')">
                    <a :href="urls.terms" class="text-ink-2 hover:text-ink">{{ t('landing.footer.terms') }}</a>
                    <a :href="urls.app" class="text-ink-2 hover:text-ink">{{ t('landing.footer.open_app') }}</a>
                </nav>
                <p>{{ t('landing.footer.note') }}</p>
                <p>{{ t('app.legal') }}</p>
            </div>
        </footer>
    </div>
</template>
