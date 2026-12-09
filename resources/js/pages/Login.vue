<script setup lang="ts">
import { ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { AxiosError } from 'axios';
import { WeakKdfError } from '@/crypto/kdf';
import Button from 'primevue/button';
import Card from 'primevue/card';
import InputText from 'primevue/inputtext';
import Password from 'primevue/password';
import Message from 'primevue/message';

import { useAuthStore } from '@/stores/auth';
import { metaDelServidor, registroAbierto } from '@/services/instancia';
import AppLogo from '@/components/AppLogo.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';

const auth = useAuthStore();
const router = useRouter();
const route = useRoute();

const email = ref('');
const password = ref('');
const loading = ref(false);
// Errores que llegan del callback de Google (redirección del servidor).
const ERRORES_GOOGLE: Record<string, string> = {
    google: 'No se pudo iniciar sesión con Google.',
    'google-email': 'Google no confirmó que ese email esté verificado. Usá tu contraseña maestra.',
    'registro-cerrado': 'Esta instancia no acepta cuentas nuevas: solo pueden entrar las que ya existen.',
};
const error = ref(ERRORES_GOOGLE[String(route.query.error ?? '')] ?? '');
const puedeRegistrarse = registroAbierto();

// Solo en la instancia demo: el servidor publica las credenciales en el <head>.
const meta = metaDelServidor;
const demo = meta('demo-email') ? { email: meta('demo-email'), password: meta('demo-password') } : null;

async function enterDemo(): Promise<void> {
    if (!demo) return;
    email.value = demo.email;
    password.value = demo.password;
    await submit();
}

async function submit(): Promise<void> {
    error.value = '';
    loading.value = true;
    try {
        await auth.login(email.value.trim(), password.value);
        password.value = '';
        await router.push({ name: 'vault' });
    } catch (e) {
        error.value =
            e instanceof WeakKdfError
                ? e.message
                : e instanceof AxiosError && e.response?.status === 429
                ? 'Demasiados intentos. Esperá un momento y volvé a probar.'
                : e instanceof AxiosError && e.response?.status === 422
                ? 'Email o contraseña maestra incorrectos.'
                : e instanceof AxiosError && !e.response
                  ? 'Sin conexión. Iniciar sesión necesita red; después podrás usar la bóveda sin conexión.'
                  : 'No se pudo iniciar sesión. Intentá de nuevo.';
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <div class="relative flex min-h-screen items-center justify-center bg-surface-100 p-4 dark:bg-surface-950">
        <div class="absolute right-4 top-4"><ThemeToggle /></div>
        <div class="w-full max-w-md">
            <AppLogo class="mx-auto mb-6 w-56" />
            <div
                v-if="demo"
                class="mb-4 flex flex-col gap-3 rounded-lg border border-primary-200 bg-primary-50 p-4 text-sm dark:border-primary-800 dark:bg-primary-950"
            >
                <div>
                    <p class="font-semibold">Probá la demo</p>
                    <p class="text-surface-600 dark:text-surface-300">
                        Una bóveda de ejemplo, compartida y con datos ficticios, que se reinicia todas las noches.
                        No guardes claves reales ahí.
                    </p>
                    <p class="mt-1 break-all text-surface-500">
                        {{ demo.email }} · contraseña maestra <span class="font-mono">{{ demo.password }}</span>
                    </p>
                </div>
                <Button type="button" label="Entrar a la demo" icon="pi pi-play" :loading="loading" @click="enterDemo" />
            </div>
            <Card>
            <template #title>Ingresá a tu bóveda</template>
            <template #content>
                <form class="flex flex-col gap-4" @submit.prevent="submit">
                    <Message v-if="error" severity="error" :closable="false">{{ error }}</Message>

                    <div class="flex flex-col gap-2">
                        <label for="email" class="font-medium">Email</label>
                        <InputText id="email" v-model="email" type="email" autocomplete="username" required autofocus />
                    </div>

                    <div class="flex flex-col gap-2">
                        <label for="password" class="font-medium">Contraseña maestra</label>
                        <Password
                            id="password"
                            v-model="password"
                            :feedback="false"
                            toggle-mask
                            input-class="w-full"
                            class="w-full"
                            autocomplete="current-password"
                            required
                        />
                    </div>

                    <Button type="submit" label="Desbloquear" icon="pi pi-unlock" :loading="loading" />

                    <div class="flex items-center gap-2 text-xs text-surface-400">
                        <span class="h-px flex-1 bg-surface-200 dark:bg-surface-700" /> o
                        <span class="h-px flex-1 bg-surface-200 dark:bg-surface-700" />
                    </div>
                    <Button
                        type="button"
                        label="Continuar con Google"
                        icon="pi pi-google"
                        severity="secondary"
                        outlined
                        @click="auth.loginWithGoogle()"
                    />

                    <p v-if="puedeRegistrarse" class="text-center text-sm text-surface-500">
                        ¿No tenés cuenta?
                        <RouterLink :to="{ name: 'register' }" class="text-primary hover:underline">
                            Crear una
                        </RouterLink>
                    </p>
                </form>
            </template>
            </Card>
            <p class="mt-4 text-center text-xs text-surface-400">
                <RouterLink :to="{ name: 'about' }" class="hover:text-primary hover:underline">Acerca de Secretos</RouterLink>
            </p>
        </div>
    </div>
</template>
