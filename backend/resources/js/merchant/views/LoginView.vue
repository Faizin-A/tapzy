<template>
    <main class="min-h-dvh bg-canvas">
        <div class="mx-auto grid min-h-dvh w-full max-w-6xl content-center gap-8 px-4 py-8 sm:px-6 md:grid-cols-[minmax(0,1.1fr)_minmax(360px,0.9fr)] md:gap-12 lg:gap-16 lg:px-8">
            <section class="hidden md:block">
                <div class="flex items-center gap-3">
                    <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-brand-600 text-sm font-semibold text-white">TZ</span>
                    <div>
                        <p class="text-sm font-semibold text-ink">TAPZY Merchant</p>
                        <p class="text-sm text-muted">Smart Queue & Ordering</p>
                    </div>
                </div>
                <h1 class="mt-10 max-w-lg text-4xl font-medium leading-tight tracking-tight text-ink lg:text-5xl">
                    Kelola antrean dan pesanan toko
                </h1>
                <p class="mt-4 max-w-md text-base leading-7 text-muted">
                    Atur nomor antrean, lanjutkan pelayanan, dan pantau pesanan pelanggan dari satu tempat.
                </p>
                <div class="mt-8 flex flex-wrap items-center gap-x-5 gap-y-3 text-sm text-muted" aria-label="Fitur merchant">
                    <span class="inline-flex items-center gap-2"><AppIcon name="users" size="sm" class="text-brand-700" />Antrean</span>
                    <span class="inline-flex items-center gap-2"><AppIcon name="bag" size="sm" />Pesanan</span>
                    <span class="inline-flex items-center gap-2"><AppIcon name="receipt" size="sm" />Rekap toko</span>
                </div>
            </section>

            <section class="w-full md:justify-self-end">
                <div class="mb-6 flex items-center gap-3 md:hidden">
                    <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-brand-600 text-sm font-semibold text-white">TZ</span>
                    <div>
                        <p class="text-sm font-semibold text-ink">TAPZY Merchant</p>
                        <p class="text-sm text-muted">Antrean dan pesanan toko</p>
                    </div>
                </div>

                <div class="rounded-2xl border border-line bg-white p-5 sm:p-7">
                    <p class="merchant-eyebrow">Area merchant</p>
                    <h2 class="mt-1 text-2xl font-medium tracking-tight text-ink">Masuk ke akun merchant</h2>
                    <p class="mt-2 text-sm leading-6 text-muted">Masukkan kode toko, username, dan password akun Anda.</p>

                        <form class="mt-6 space-y-4" @submit.prevent="submit">
                            <label class="merchant-label">
                                Kode toko
                                <input
                                    v-model.trim="storeCode"
                                    class="merchant-input mt-1"
                                    type="text"
                                    name="store_code"
                                    autocomplete="organization"
                                    placeholder="TAPZY-001"
                                    required
                                >
                            </label>

                            <label class="merchant-label">
                                Username
                                <div class="relative">
                                    <AppIcon name="user" size="sm" class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-muted" />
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
                                    <AppIcon name="lock" size="sm" class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-muted" />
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
                                        class="absolute right-2 top-1/2 flex h-9 w-9 -translate-y-1/2 items-center justify-center rounded-lg text-muted transition-colors hover:bg-stone-100"
                                        :aria-label="showPassword ? 'Sembunyikan password' : 'Tampilkan password'"
                                        :aria-pressed="showPassword"
                                        @click="showPassword = !showPassword"
                                    >
                                        <AppIcon :name="showPassword ? 'eye-off' : 'eye'" size="sm" />
                                    </button>
                                </div>
                            </label>

                            <p v-if="error" role="alert" class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm leading-5 text-rose-800">{{ error }}</p>

                            <button type="submit" class="merchant-btn-primary mt-1 w-full" :disabled="loading" :aria-busy="loading">
                                <span v-if="loading" class="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" />
                                {{ loading ? 'Memproses...' : 'Masuk' }}
                            </button>
                        </form>

                        <details class="group mt-5 rounded-lg border border-line bg-canvas px-3.5 py-3">
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 text-sm font-medium text-ink">
                                Lupa password?
                                <AppIcon name="chevron-right" size="sm" class="text-muted transition-transform group-open:rotate-90" />
                            </summary>
                            <p class="mt-2 text-xs leading-5 text-muted">
                                Untuk keamanan akun, reset password dilakukan oleh admin TAPZY. Hubungi admin dengan menyebutkan nama toko dan username Anda.
                            </p>
                        </details>
                    </div>

                <p class="mt-5 text-center text-xs text-muted">TAPZY Merchant · Antrean dan pesanan toko</p>
            </section>
        </div>
    </main>
</template>

<script setup>
import { ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AppIcon from '../components/AppIcon.vue';
import { errorMessage, login } from '../api';

const username = ref('');
const storeCode = ref('');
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
        await login({ store_code: storeCode.value, username: username.value, password: password.value });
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
