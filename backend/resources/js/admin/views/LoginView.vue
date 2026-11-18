<template>
    <main class="flex min-h-screen items-center justify-center px-4 py-10">
        <section class="w-full max-w-md rounded-2xl border border-line bg-white p-6 shadow-sm sm:p-8">
            <RouterLink to="/admin/login" class="text-xl font-bold tracking-tight text-ink">TAPZY <span class="font-medium text-muted">Admin</span></RouterLink>
            <h1 class="mt-8 text-2xl font-bold text-ink">Masuk ke Super Admin</h1>
            <p class="mt-2 text-sm text-muted">Gunakan akun Super Admin TAPZY untuk melanjutkan.</p>

            <p v-if="notice" class="mt-5 rounded-lg bg-warning-50 p-3 text-sm text-warning-800">{{ notice }}</p>
            <form class="mt-6 space-y-4" @submit.prevent="submit">
                <label class="block text-sm font-medium text-ink">
                    Username
                    <input v-model.trim="username" class="mt-1 w-full rounded-lg border border-line px-3 py-2.5 outline-none focus:border-brand-500" autocomplete="username" required>
                </label>
                <label class="block text-sm font-medium text-ink">
                    Password
                    <input v-model="password" class="mt-1 w-full rounded-lg border border-line px-3 py-2.5 outline-none focus:border-brand-500" type="password" autocomplete="current-password" required>
                </label>
                <p v-if="error" role="alert" class="rounded-lg bg-rose-50 p-3 text-sm text-rose-700">{{ error }}</p>
                <button class="w-full rounded-lg bg-brand-600 px-4 py-2.5 font-semibold text-white disabled:cursor-wait disabled:opacity-60" type="submit" :disabled="submitting">
                    {{ submitting ? 'Memeriksa…' : 'Masuk' }}
                </button>
            </form>
            <p class="mt-6 text-center text-xs text-muted">Area khusus pengelola platform</p>
        </section>
    </main>
</template>

<script setup>
import { computed, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { errorMessage, getCurrentUser, login } from '../api';

const route = useRoute();
const router = useRouter();
const username = ref('');
const password = ref('');
const error = ref('');
const submitting = ref(false);

const notice = computed(() => ({
    role: 'Sesi ini tidak memiliki akses Super Admin. Masuk menggunakan akun Super Admin.',
    session: 'Sesi Anda berakhir. Masuk kembali untuk melanjutkan.',
    connection: 'Tidak dapat memeriksa sesi. Periksa koneksi lalu coba lagi.',
}[route.query.reason] ?? ''));

async function submit() {
    submitting.value = true;
    error.value = '';
    try {
        await login({ username: username.value, password: password.value });
        password.value = '';
        const user = await getCurrentUser();
        if (user?.role !== 'super_admin' || user?.store != null) throw new Error('Akun ini tidak memiliki akses Super Admin.');
        await router.replace({ name: 'admin-dashboard' });
    } catch (failure) {
        password.value = '';
        error.value = errorMessage(failure);
    } finally {
        submitting.value = false;
    }
}
</script>
