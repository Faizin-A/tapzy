import { createRouter, createWebHistory } from 'vue-router';
import AdminShell from './components/AdminShell.vue';
import DashboardView from './views/DashboardView.vue';
import LoginView from './views/LoginView.vue';
import NfcCardsView from './views/NfcCardsView.vue';
import StoresView from './views/StoresView.vue';
import MerchantsView from './views/MerchantsView.vue';
import WarningsView from './views/WarningsView.vue';
import SubscriptionPlansView from './views/SubscriptionPlansView.vue';
import SubscriptionsView from './views/SubscriptionsView.vue';
import SubscriptionPaymentsView from './views/SubscriptionPaymentsView.vue';
import { getCurrentUser } from './api';

const router = createRouter({
    history: createWebHistory('/admin'),
    routes: [
        { path: '/login', name: 'admin-login', component: LoginView },
        {
            path: '/',
            component: AdminShell,
            meta: { requiresSuperAdmin: true },
            children: [
                { path: '', redirect: { name: 'admin-dashboard' } },
                { path: 'dashboard', name: 'admin-dashboard', component: DashboardView },
                { path: 'stores', name: 'admin-stores', component: StoresView },
                { path: 'nfc-cards', name: 'admin-nfc-cards', component: NfcCardsView },
                { path: 'merchants', name: 'admin-merchants', component: MerchantsView },
                { path: 'notifications', name: 'admin-notifications', component: WarningsView },
                { path: 'subscription-plans', name: 'admin-subscription-plans', component: SubscriptionPlansView },
                { path: 'subscriptions', name: 'admin-subscriptions', component: SubscriptionsView },
                { path: 'subscription-payments', name: 'admin-subscription-payments', component: SubscriptionPaymentsView },
            ],
        },
        { path: '/:pathMatch(.*)*', redirect: { name: 'admin-dashboard' } },
    ],
    scrollBehavior() {
        return { top: 0 };
    },
});

router.beforeEach(async (to) => {
    if (to.name === 'admin-login') {
        try {
            const user = await getCurrentUser();
            if (user?.role === 'super_admin' && user?.store == null) return { name: 'admin-dashboard' };
        } catch {
            // Guests can open the login page.
        }
        return true;
    }

    if (!to.matched.some((record) => record.meta.requiresSuperAdmin)) return true;

    try {
        const user = await getCurrentUser();
        if (user?.role === 'super_admin' && user?.store == null) return true;

        return { name: 'admin-login', query: { reason: 'role' } };
    } catch (error) {
        const reason = error?.response?.status === 401 ? 'session' : 'connection';
        return { name: 'admin-login', query: { reason } };
    }
});

export default router;
