<template>
    <main class="relative min-h-dvh overflow-hidden bg-canvas">
        <div class="pointer-events-none absolute -right-24 -top-24 h-72 w-72 rounded-full bg-brand-100/70 blur-2xl" />
        <div class="pointer-events-none absolute -bottom-24 -left-20 h-72 w-72 rounded-full bg-cyan-100/80 blur-2xl" />

        <div class="relative mx-auto flex min-h-dvh max-w-5xl items-center justify-center px-4 py-8 sm:px-6">
            <div class="grid w-full items-center gap-10 md:grid-cols-[1.05fr_0.95fr] md:gap-14">
                <section class="hidden md:block">
                    <div class="flex items-center gap-3">
                        <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-brand-600 text-base font-black text-white shadow-card">TZ</span>
                        <div>
                            <p class="text-sm font-extrabold tracking-tight text-ink">TAPZY</p>
                            <p class="text-xs font-medium text-muted">Smart Queue & Ordering</p>
                        </div>
                    </div>
                    <h1 class="mt-8 max-w-md text-4xl font-extrabold leading-tight tracking-[-0.035em] text-ink">
                        Kelola antrean toko,<br>
                        <span class="text-brand-600">lebih tenang.</span>
                    </h1>
                    <p class="mt-4 max-w-sm text-sm leading-6 text-muted">
                        Satu tempat untuk antrean, pesanan, menu, dan rekap harian. Dirancang untuk operasional toko yang cepat.
                    </p>
                    <div class="mt-8 grid max-w-sm grid-cols-3 gap-2">
                        <div class="rounded-2xl border border-line bg-white/70 px-3 py-3">
                            <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-info-50 text-info-600"><AppIcon name="users" size="sm" /></span>
                            <p class="mt-2 text-xs font-bold text-ink">Antrean</p>
                        </div>
                        <div class="rounded-2xl border border-line bg-white/70 px-3 py-3">
                            <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-success-50 text-success-700"><AppIcon name="bag" size="sm" /></span>
                            <p class="mt-2 text-xs font-bold text-ink">Pesanan</p>
                        </div>
                        <div class="rounded-2xl border border-line bg-white/70 px-3 py-3">
                            <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-cyan-50 text-cyan-700"><AppIcon name="receipt" size="sm" /></span>
                            <p class="mt-2 text-xs font-bold text-ink">Rekap</p>
                        </div>
                    </div>
                </section>

                <section class="w-full">
                    <div class="mb-6 flex items-center gap-3 md:hidden">
                        <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-brand-600 text-sm font-black text-white shadow-card">TZ</span>
                        <div>
                            <p class="text-base font-extrabold tracking-tight text-ink">TAPZY Merchant</p>
                            <p class="text-xs text-muted">Masuk ke toko Anda</p>
                        </div>
                    </div>

                    <div class="rounded-[1.75rem] border border-line bg-white p-5 shadow-card sm:p-7">
                        <p class="merchant-eyebrow">Merchant</p>
                        <h2 class="mt-1 text-2xl font-extrabold tracking-tight text-ink">Selamat datang kembali</h2>
                        <p class="mt-1.5 text-sm leading-6 text-muted">Gunakan username dan password akun merchant Anda.</p>

                        <form class="mt-6 space-y-4" @submit.prevent="submit">
                            <label class="merchant-label">
                                Username
                                <div class="relative">
                                    <AppIcon name="user" size="sm" class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-stone-400" />
                                    <input
                                        v-model.trim="username"
                                        class="merchant-input pl-10"
                                        autocomplete="username"
                                        autocapitalize="none"
                                        spellcheck="false"
                                        placeholder="username merchant"
                                        required
                                    >
                                </div>
                            </label>

                            <label class="merchant-label">
                                Password
                                <div class="relative">
                                    <AppIcon name="lock" size="sm" class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-stone-400" />
                                    <input
                                        v-model="password"
                                        class="merchant-input pl-10 pr-12"
                                        :type="showPassword ? 'text' : 'password'"
                                        autocomplete="current-password"
                                        placeholder="Masukkan password"
                                        required
                                    >
                                    <button
                                        type="button"
                                        class="absolute right-2 top-1/2 flex h-9 w-9 -translate-y-1/2 items-center justify-center rounded-xl text-stone-500 hover:bg-stone-100"
                                        :aria-label="showPassword ? 'Sembunyikan password' : 'Tampilkan password'"
                                        :aria-pressed="showPassword"
                                        @click="showPassword = !showPassword"
                                    >
                                        <AppIcon :name="showPassword ? 'eye-off' : 'eye'" size="sm" />
                                    </button>
                                </div>
                            </label>

                            <p v-if="error" role="alert" class="rounded-xl border border-brand-200 bg-brand-50 p-3 text-sm leading-5 text-brand-700">{{ error }}</p>

                            <button type="submit" class="merchant-btn-primary mt-1 w-full" :disabled="loading" :aria-busy="loading">
                                <span v-if="loading" class="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" />
                                {{ loading ? 'Memproses...' : 'Masuk ke toko' }}
                            </button>
                        </form>

                        <details class="group mt-5 rounded-2xl border border-line bg-canvas px-3.5 py-3">
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 text-sm font-semibold text-stone-700">
                                Lupa password?
                                <AppIcon name="chevron-right" size="sm" class="text-stone-400 transition-transform group-open:rotate-90" />
                            </summary>
                            <p class="mt-2 text-xs leading-5 text-muted">
                                Untuk keamanan akun, reset password dilakukan oleh admin TAPZY. Hubungi admin dengan menyebutkan nama toko dan username Anda.
                            </p>
                        </details>
                    </div>

                    <p class="mt-5 text-center text-xs text-muted">TAPZY Merchant · Antrean & pesanan toko</p>
                </section>
            </div>
        </div>
    </main>
</template>

<script setup>
import { ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AppIcon from '../components/AppIcon.vue';
import { errorMessage, login } from '../api';

const username = ref('');
const password = ref('');
const showPassword = ref(false);
const error = ref('');
const loading = ref(false);
const route = useRoute();
const router = useRouter();

async function submit() {
    if (loading.value) return;

    loading.value = true;
    error.value = '';

    try {
        await login({ username: username.value, password: password.value });
        password.value = '';
        const next = typeof route.query.next === 'string' && route.query.next.startsWith('/merchant/')
            ? route.query.next.replace(/^\/merchant/, '')
            : '/queues';
        await router.replace(next || '/queues');
    } catch (failure) {
        error.value = failure?.message === 'Akun ini tidak memiliki akses dashboard merchant.'
            ? failure.message
            : errorMessage(failure);
    } finally {
        loading.value = false;
    }
}
</script>
