import '@fontsource-variable/inter';
import '../css/app.css';

import { createApp } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';

import App from './App.vue';
import { signIn } from './lib/session';
import CheckoutPage from './pages/CheckoutPage.vue';
import DashboardPage from './pages/DashboardPage.vue';
import SettingsPage from './pages/SettingsPage.vue';

const router = createRouter({
    history: createWebHistory(),
    routes: [
        { path: '/', name: 'invoices', component: DashboardPage },
        { path: '/invoices/:id', name: 'invoice', component: DashboardPage },
        { path: '/settings', name: 'settings', component: SettingsPage },
        { path: '/pay/:id', name: 'checkout', component: CheckoutPage, props: true },
    ],
});

// The payment page is public; only the merchant pages need the API key.
if (!window.location.pathname.startsWith('/pay/')) void signIn();

createApp(App).use(router).mount('#app');
