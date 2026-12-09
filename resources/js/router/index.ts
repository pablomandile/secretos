import { createRouter, createWebHistory } from 'vue-router';

import { useAuthStore } from '@/stores/auth';
import { useKeychainStore } from '@/stores/keychain';
import { registroAbierto } from '@/services/instancia';

const router = createRouter({
    history: createWebHistory(),
    routes: [
        { path: '/', redirect: '/app' },
        {
            path: '/login',
            name: 'login',
            component: () => import('@/pages/Login.vue'),
            meta: { guest: true },
        },
        {
            path: '/register',
            name: 'register',
            component: () => import('@/pages/Register.vue'),
            meta: { guest: true },
            // Con REGISTRATION_ENABLED=false el servidor rechaza el alta: ni mostrar el formulario.
            beforeEnter: () => (registroAbierto() ? true : { name: 'login' }),
        },
        {
            path: '/unlock',
            name: 'unlock',
            component: () => import('@/pages/Unlock.vue'),
            meta: { requiresAuth: true },
        },
        {
            path: '/setup',
            name: 'setup',
            component: () => import('@/pages/SetupKey.vue'),
            meta: { requiresAuth: true },
        },
        {
            path: '/app',
            name: 'vault',
            component: () => import('@/pages/Vault.vue'),
            meta: { requiresAuth: true, requiresUnlocked: true },
        },
        {
            path: '/app/trash',
            name: 'trash',
            component: () => import('@/pages/Trash.vue'),
            meta: { requiresAuth: true, requiresUnlocked: true },
        },
        {
            path: '/app/settings',
            name: 'settings',
            component: () => import('@/pages/Settings.vue'),
            meta: { requiresAuth: true, requiresUnlocked: true },
        },
        {
            path: '/app/health',
            name: 'health',
            component: () => import('@/pages/HealthReport.vue'),
            meta: { requiresAuth: true, requiresUnlocked: true },
        },
        {
            path: '/acerca-de',
            name: 'about',
            component: () => import('@/pages/About.vue'),
            meta: { public: true },
        },
    ],
});

router.beforeEach(async (to) => {
    const auth = useAuthStore();
    const keychain = useKeychainStore();

    // Al primer acceso, averiguamos si hay sesión viva (sobrevive a un refresh).
    if (!auth.ready) {
        await auth.fetchSession();
    }

    // Páginas públicas (p. ej. «Acerca de»): se ven con o sin sesión, y sin pasar
    // por el setup de la clave maestra.
    if (to.meta.public) return true;

    const authed = auth.isAuthenticated;
    const needsSetup = auth.needsSetup; // sesión activa pero sin bóveda configurada
    const unlocked = !keychain.isLocked;

    if (to.meta.guest && authed) {
        return needsSetup ? { name: 'setup' } : unlocked ? { name: 'vault' } : { name: 'unlock' };
    }
    if (to.meta.requiresAuth && !authed) {
        return { name: 'login' };
    }
    // Setup tiene prioridad: cuenta autenticada (p.ej. vía Google) sin clave maestra.
    if (needsSetup && to.name !== 'setup') {
        return { name: 'setup' };
    }
    if (!needsSetup && to.name === 'setup') {
        return unlocked ? { name: 'vault' } : { name: 'unlock' };
    }
    if (to.meta.requiresUnlocked && !unlocked) {
        return { name: 'unlock' };
    }
    if (to.name === 'unlock' && unlocked) {
        return { name: 'vault' };
    }
    return true;
});

export default router;
