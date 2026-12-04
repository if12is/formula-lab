/**
 * The landing page's icons and anchors (W-05). The icons live here, not in config/landing.php, because the kit's Vite plugin bundles only the
 * `ph:*` names it finds under resources/js: an icon named anywhere else would not load offline or under the page's CSP.
 */
export const problemIcons = {
    spreadsheets: 'ph:table',
    landed: 'ph:truck',
    compliance: 'ph:files',
    ai_numbers: 'ph:robot',
};

export const featureIcons = {
    engine: 'ph:function',
    costing: 'ph:coins',
    tiers: 'ph:chart-line-up',
    compliance: 'ph:shield-check',
    lab: 'ph:flask',
    production: 'ph:barcode',
    assistant: 'ph:sparkle',
    calculators: 'ph:calculator',
    sanad: 'ph:plugs-connected',
    offline: 'ph:desktop-tower',
};

/** The mark beside a comparison cell. `neutral` has none: the sentence carries the meaning. */
export const stateIcons = {
    yes: { icon: 'ph:check-circle-fill', tone: 'text-success' },
    no: { icon: 'ph:minus-circle', tone: 'text-ink-3' },
    soon: { icon: 'ph:clock', tone: 'text-warning-ink' },
    not_listed: { icon: 'ph:question', tone: 'text-ink-3' },
    neutral: null,
};

/** The page sections, in order: the id of each <section> and the nav label. */
export const sections = [
    { id: 'problem', labelKey: 'landing.nav.problem' },
    { id: 'features', labelKey: 'landing.nav.features' },
    { id: 'plans', labelKey: 'landing.nav.plans' },
    { id: 'compare', labelKey: 'landing.nav.compare' },
];

/** Keeps a figure (a date, "398 EGP") in its own left-to-right run inside an Arabic sentence that is built as plain text. */
export const isolate = (text) => `⁦${text}⁩`;
