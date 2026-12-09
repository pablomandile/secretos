<script setup lang="ts">
import { AxiosError } from 'axios';
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import Button from 'primevue/button';
import Card from 'primevue/card';
import Password from 'primevue/password';
import Message from 'primevue/message';

import { useAuthStore } from '@/stores/auth';
import AppLogo from '@/components/AppLogo.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';

const auth = useAuthStore();
const router = useRouter();

const password = ref('');
const loading = ref(false);
const error = ref('');

async function submit(): Promise<void> {
    error.value = '';
    loading.value = true;
    try {
        await auth.unlock(password.value);
        password.value = '';
        await router.push({ name: 'vault' });
    } catch (e) {
        // Fallo del tag GCM (OperationError) = contraseña incorrecta (validación 100% local).
        // Cualquier otro error (WASM, WebCrypto no disponible, formato) NO es la contraseña.
        // En una sesión abierta con Google la clave se valida contra el servidor
        // (/auth/verify): 422 = incorrecta, 429 = demasiados intentos, sin respuesta = sin red.
        if ((e instanceof DOMException && e.name === 'OperationError') || (e instanceof AxiosError && e.response?.status === 422)) {
            error.value = 'Contraseña maestra incorrecta.';
        } else if (e instanceof AxiosError && e.response?.status === 429) {
            error.value = 'Demasiados intentos. Esperá un momento y volvé a probar.';
        } else if (e instanceof AxiosError && !e.response) {
            error.value = 'Sin conexión. Después de entrar con Google, el primer desbloqueo necesita red.';
        } else {
            console.error('Error al desbloquear', e);
            const detail = e instanceof Error ? e.message : String(e);
            error.value = `No se pudo desbloquear (no es la contraseña): ${detail}`;
        }
    } finally {
        loading.value = false;
    }
}

async function logout(): Promise<void> {
    await auth.logout();
    await router.push({ name: 'login' });
}
</script>

<template>
    <div class="relative flex min-h-screen items-center justify-center bg-surface-100 p-4 dark:bg-surface-950">
        <div class="absolute right-4 top-4"><ThemeToggle /></div>
        <div class="w-full max-w-md">
            <AppLogo class="mx-auto mb-6 w-56" />
            <Card>
            <template #title>
                <span class="flex items-center gap-2">
                    <i class="pi pi-lock text-primary" />
                    Bóveda bloqueada
                </span>
            </template>
            <template #subtitle>
                <span v-if="auth.user">{{ auth.user.email }}</span>
            </template>
            <template #content>
                <form class="flex flex-col gap-4" @submit.prevent="submit">
                    <Message v-if="error" severity="error" :closable="false">{{ error }}</Message>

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
                            autofocus
                        />
                    </div>

                    <Button type="submit" label="Desbloquear" icon="pi pi-unlock" :loading="loading" />

                    <Button label="Cerrar sesión" link size="small" @click="logout" />
                </form>
            </template>
            </Card>
        </div>
    </div>
</template>
