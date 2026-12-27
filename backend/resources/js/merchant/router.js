import { createRouter, createWebHistory } from 'vue-router';
import ProfileView from './views/ProfileView.vue';
import ProfileStoreView from './views/ProfileStoreView.vue';
import ProfilePasswordView from './views/ProfilePasswordView.vue';
import ProductListView from './views/ProductListView.vue';
import ProductFormView from './views/ProductFormView.vue';
import ProductDetailView from './views/ProductDetailView.vue';
import QueueListView from './views/QueueListView.vue';
import QueueDetailView from './views/QueueDetailView.vue';
import ManualQueueView from './views/ManualQueueView.vue';
import LoginView from './views/LoginView.vue';
import NotificationsView from './views/NotificationsView.vue';
import ResetView from './views/ResetView.vue';
import SubscriptionView from './views/SubscriptionView.vue';
import { getCurrentUser } from './api';

const router = createRouter({
    history: createWebHistory('/merchant'),
    routes: [
        { path: '/login', name: 'merchant-login', component: LoginView, meta: { guest: true } },
        { path: '/', redirect: '/queues' },
        { path: '/dashboard', redirect: '/queues' },
        { path: '/queues', name: 'merchant-queues', component: QueueListView },
        { path: '/queues/manual', name: 'merchant-queue-manual', component: ManualQueueView },
        { path: '/queues/:id', name: 'merchant-queue-detail', component: QueueDetailView },
        { path: '/reset', name: 'merchant-reset', component: ResetView },
        { path: '/profile', name: 'merchant-profile', component: ProfileView },
        { path: '/profile/store', name: 'merchant-profile-store', component: ProfileStoreView },
        { path: '/profile/password', name: 'merchant-profile-password', component: ProfilePasswordView },
        { path: '/notifications', name: 'merchant-notifications', component: NotificationsView },
        { path: '/subscription', name: 'merchant-subscription', component: SubscriptionView },
        { path: '/products', name: 'merchant-products', component: ProductListView },
        { path: '/products/new', name: 'merchant-product-create', component: ProductFormView },
        { path: '/products/:id/edit', name: 'merchant-product-edit', component: ProductFormView },
        { path: '/products/:id', name: 'merchant-product-detail', component: ProductDetailView },
    ],
    scrollBehavior() { return { top: 0 }; },
});

router.beforeEach(async (to) => {
    try {
        const user = await getCurrentUser();
        if (user?.role !== 'merchant' || !user?.store?.id) {
            return to.name === 'merchant-login' ? true : { name: 'merchant-login' };
        }

        return to.name === 'merchant-login' ? { name: 'merchant-queues' } : true;
    } catch (error) {
        if (error?.response?.status === 401) {
            return to.name === 'merchant-login' ? true : { name: 'merchant-login', query: { next: to.fullPath } };
        }

        return true;
    }
});

export default router;
