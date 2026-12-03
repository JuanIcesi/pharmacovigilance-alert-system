import {
    createRouter,
    createWebHistory,
} from 'vue-router';

import { useAuth } from '../composables/useAuth';

import LoginView from '../views/LoginView.vue';
import OrdersView from '../views/OrdersView.vue';

const router = createRouter({
    history: createWebHistory(),

    routes: [
        {
            path: '/',
            redirect: '/pharmacovigilance/orders',
        },
        {
            path: '/pharmacovigilance/login',
            name: 'login',
            component: LoginView,
        },
        {
            path: '/pharmacovigilance/orders',
            name: 'orders',
            component: OrdersView,
            meta: {
                requiresAuth: true,
            },
        },
    ],
});

router.beforeEach(async (to) => {
    const { user, fetchUser } = useAuth();

    try {
        await fetchUser();
    } catch {
        if (to.meta.requiresAuth) {
            return {
                name: 'login',
                query: {
                    session: 'unavailable',
                },
            };
        }

        return true;
    }

    if (to.meta.requiresAuth && !user.value) {
        return { name: 'login' };
    }

    if (to.name === 'login' && user.value) {
        return { name: 'orders' };
    }

    return true;
});

export default router;