/**
 * The navigation (sidebar or top bar), defined once. Labels are lang keys (lang/<locale>/nav.php); icons are Phosphor.
 * AppLayout renders it and derives the breadcrumbs from it. Sections not built yet point at the
 * ComingSoon placeholder (config/ui.php `placeholder_sections`); a section leaves that list when
 * it gets its own route. A group without `labelKey` is unlabelled: its items sit in the top bar as plain
 * links (and at the top of the sidebar); a labelled group is a dropdown in the top bar and a section in the sidebar.
 * An item with `requires` (cost, price, percentage) is offered only to a role that is sent that field group (U-07).
 * The same definition serves both layouts. An item with a `parentId` is listed in the sidebar and shows that item before it in the breadcrumbs.
 */
export const navigation = [
    {
        id: 'overview',
        items: [{ id: 'dashboard', href: '/', icon: 'ph:squares-four', labelKey: 'nav.dashboard', exact: true }],
    },
    {
        id: 'formulation',
        labelKey: 'nav.groups.formulation',
        items: [
            { id: 'formulas', href: '/formulas', icon: 'ph:flask', labelKey: 'nav.formulas' },
            { id: 'materials', href: '/materials', icon: 'ph:cube', labelKey: 'nav.materials' },
            { id: 'shipments', href: '/shipments', icon: 'ph:truck', labelKey: 'nav.shipments', requires: 'cost' },
            { id: 'shipments-intake', href: '/shipments/intake', icon: 'ph:package', labelKey: 'nav.shipments_intake', parentId: 'shipments', requires: 'cost' },
            { id: 'families', href: '/families', icon: 'ph:tree-structure', labelKey: 'nav.families' },
            { id: 'templates', href: '/templates', icon: 'ph:files', labelKey: 'nav.templates' },
            { id: 'starting-points', href: '/starting-points', icon: 'ph:ruler', labelKey: 'nav.starting_points' },
            { id: 'packaging', href: '/packaging', icon: 'ph:package', labelKey: 'nav.packaging' },
            { id: 'calculators', href: '/calculators', icon: 'ph:calculator', labelKey: 'nav.calculators' },
            { id: 'tiers', href: '/tiers', icon: 'ph:stack', labelKey: 'nav.tiers', requires: 'cost' },
        ],
    },
    {
        id: 'quality',
        labelKey: 'nav.groups.quality',
        items: [
            { id: 'compliance', href: '/compliance', icon: 'ph:seal-check', labelKey: 'nav.compliance' },
            { id: 'eda', href: '/eda', icon: 'ph:file-text', labelKey: 'nav.eda' },
            { id: 'lab', href: '/lab', icon: 'ph:test-tube', labelKey: 'nav.lab' },
            { id: 'lab-protocols', href: '/lab/protocols', icon: 'ph:list-checks', labelKey: 'nav.lab_protocols', parentId: 'lab' },
            { id: 'coa', href: '/coa', icon: 'ph:file-magnifying-glass', labelKey: 'nav.coa' },
            { id: 'data-quality', href: '/data-quality', icon: 'ph:chart-pie-slice', labelKey: 'nav.data_quality' },
            { id: 'measurements', href: '/measurements', icon: 'ph:ruler', labelKey: 'nav.measurements' },
            { id: 'data-qa', href: '/data-qa', icon: 'ph:broom', labelKey: 'nav.data_qa', requires: 'percentage' },
            { id: 'reference-data', href: '/reference-data', icon: 'ph:books', labelKey: 'nav.reference_data' },
        ],
    },
    {
        id: 'operations',
        labelKey: 'nav.groups.operations',
        items: [
            { id: 'price-lists', href: '/price-lists', icon: 'ph:tag', labelKey: 'nav.price_lists', requires: 'price' },
            { id: 'price-ladder', href: '/price-ladder', icon: 'ph:stairs', labelKey: 'nav.price_ladder', requires: 'price' },
            { id: 'production', href: '/production', icon: 'ph:factory', labelKey: 'nav.production' },
            { id: 'production-trace', href: '/production/trace', icon: 'ph:path', labelKey: 'nav.production_trace', parentId: 'production' },
            { id: 'production-batch-costs', href: '/production/batch-costs', icon: 'ph:chart-line-up', labelKey: 'nav.production_batch_costs', parentId: 'production', requires: 'cost' },
        ],
    },
    {
        id: 'system',
        labelKey: 'nav.groups.system',
        items: [
            { id: 'settings', href: '/settings', icon: 'ph:gear', labelKey: 'nav.settings', exact: true },
            { id: 'exports', href: '/exports', icon: 'ph:printer', labelKey: 'nav.exports' },
            { id: 'system-health', href: '/system/health', icon: 'ph:heartbeat', labelKey: 'nav.system_health' },
            { id: 'sync-conflicts', href: '/sync/conflicts', icon: 'ph:arrows-clockwise', labelKey: 'nav.sync_conflicts' },
            { id: 'exchange-rates', href: '/settings/exchange-rates', icon: 'ph:currency-circle-dollar', labelKey: 'nav.exchange_rates', parentId: 'settings' },
            { id: 'license', href: '/settings/license', icon: 'ph:seal-check', labelKey: 'nav.license', parentId: 'settings' },
        ],
    },
];

export const homeItem = navigation[0].items[0];

/** The flat list of destinations, for the breadcrumbs and the command palette. */
export const navigationItems = navigation.flatMap((group) => group.items.map((item) => ({ ...item, groupId: group.id })));

/** The destination a path belongs to (the longest href that prefixes it), or null. */
export function findNavigationItem(path) {
    const clean = path.split('?')[0];

    return navigationItems
        .filter((item) => (item.exact ? clean === item.href : clean === item.href || clean.startsWith(`${item.href}/`)))
        .sort((a, b) => b.href.length - a.href.length)[0] ?? null;
}
