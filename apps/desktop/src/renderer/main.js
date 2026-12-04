import '@kit/theme-boot.js';
import './style.css';
import { createApp } from 'vue';
import { createRouter, createWebHashHistory } from 'vue-router';
import { arLabels, createKit } from '@kit';
import { vueRouterKit } from '@kit/adapters/vue-router';
import App from './App.vue';
import Overview from './pages/Overview.vue';
import Materials from './pages/Materials.vue';
import Formulas from './pages/Formulas.vue';
import FormulaShow from './pages/FormulaShow.vue';
import FormulaForm from './pages/FormulaForm.vue';
import Conflicts from './pages/Conflicts.vue';
import Updates from './pages/Updates.vue';
import { useT } from './composables/useT';

// Hash history: the page is a local file, there is no server to answer other paths.
const router = createRouter({
    history: createWebHashHistory(),
    routes: [
        { path: '/', component: Overview },
        { path: '/materials', component: Materials },
        { path: '/formulas', component: Formulas },
        { path: '/formulas/new', component: FormulaForm, props: { mode: 'new' } },
        { path: '/formulas/:id', component: FormulaShow, props: true },
        { path: '/formulas/:id/version', component: FormulaForm, props: (route) => ({ mode: 'version', id: route.params.id }) },
        { path: '/conflicts', component: Conflicts },
        { path: '/updates', component: Updates },
    ],
});

const { t } = useT();

createApp(App)
    .use(router)
    .use(createKit({
        ...vueRouterKit(router),
        locale: { code: 'ar', dir: 'rtl' },
        labels: { ar: { ...arLabels, none: t('common.none') } },
        brand: { name: t('app.name') },
    }))
    .mount('#app');
