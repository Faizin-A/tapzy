<template>
    <div class="min-h-screen bg-canvas text-ink">
        <aside class="fixed inset-y-0 left-0 z-40 hidden w-72 flex-col border-r border-line bg-white px-4 py-5 lg:flex">
            <RouterLink :to="{ name: 'admin-dashboard' }" class="flex items-center gap-3 rounded-2xl px-3 py-2">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-ink text-sm font-medium text-white">TZ</span>
                <span>
                    <span class="block text-sm font-semibold text-ink">TAPZY</span>
                    <span class="block text-xs font-medium text-muted">Super Admin</span>
                </span>
            </RouterLink>

            <nav class="mt-6 space-y-1">
                <RouterLink
                    v-for="item in navigation"
                    :key="item.name"
                    :to="{ name: item.name }"
                    class="flex items-center gap-3 rounded-2xl px-3 py-2.5 text-sm font-semibold text-muted transition hover:bg-brand-50 hover:text-brand-700"
                    :class="isActive(item.name) ? 'bg-brand-50 text-brand-700' : ''"
                >
                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-canvas text-brand-600" :class="isActive(item.name) ? 'bg-brand-100' : ''">
                        <svg viewBox="0 0 24 24" fill="none" class="h-4 w-4" aria-hidden="true">
                            <path :d="item.icon" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </span>
                    {{ item.label }}
                </RouterLink>
            </nav>

            <div class="mt-auto rounded-2xl border border-line bg-canvas p-4">
                <p class="text-xs font-bold uppercase tracking-wide text-muted">Akun</p>
                <p class="mt-1 text-sm font-bold text-ink">{{ user?.name ?? 'Super Admin' }}</p>
                <button
                    class="mt-3 inline-flex min-h-10 w-full items-center justify-center rounded-xl border border-line bg-white px-3 text-sm font-bold text-ink transition hover:bg-brand-50 disabled:opacity-60"
                    :disabled="loggingOut"
                    @click="signOut"
                >
                    {{ loggingOut ? 'Keluar…' : 'Keluar' }}
                </button>
            </div>
        </aside>

        <div class="lg:pl-72">
            <header class="sticky top-0 z-30 border-b border-line bg-white/90 backdrop-blur">
                <div class="flex items-center justify-between gap-3 px-4 py-3 sm:px-6">
                    <div class="flex items-center gap-3">
                        <button
                            type="button"
                            class="flex h-10 w-10 items-center justify-center rounded-xl border border-line bg-white text-brand-700 lg:hidden"
                            aria-label="Buka menu navigasi"
                            @click="drawerOpen = true"
                        >
                            <svg viewBox="0 0 24 24" fill="none" class="h-5 w-5" aria-hidden="true">
                                <path d="M4 7h16M4 12h16M4 17h16" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                            </svg>
                        </button>
                        <RouterLink :to="{ name: 'admin-dashboard' }" class="flex items-center gap-2 lg:hidden">
                            <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-ink text-xs font-medium text-white">TZ</span>
                            <span class="text-sm font-semibold text-ink">TAPZY</span>
                        </RouterLink>
                        <div class="hidden lg:block">
                            <p class="text-xs font-bold uppercase tracking-wide text-muted">Super Admin</p>
                            <p class="text-sm font-bold text-ink">{{ user?.name ?? 'Super Admin' }}</p>
                        </div>
                    </div>

                    <button
                        class="inline-flex min-h-10 items-center justify-center rounded-xl border border-line bg-white px-3 text-sm font-bold text-ink transition hover:bg-brand-50 disabled:opacity-60 lg:hidden"
                        :disabled="loggingOut"
                        @click="signOut"
                    >
                        {{ loggingOut ? 'Keluar…' : 'Keluar' }}
                    </button>
                </div>
            </header>

            <main class="px-4 py-5 sm:px-6 sm:py-6">
                <RouterView />
            </main>
        </div>

        <div v-if="drawerOpen" class="fixed inset-0 z-50 lg:hidden">
            <button class="absolute inset-0 bg-navy/40 backdrop-blur-sm" aria-label="Tutup menu navigasi" @click="drawerOpen = false" />
            <aside class="absolute left-0 top-0 flex h-full w-80 max-w-[85vw] flex-col border-r border-line bg-white px-4 py-5 shadow-float">
                <div class="flex items-center justify-between gap-3">
                    <RouterLink :to="{ name: 'admin-dashboard' }" class="flex items-center gap-3" @click="drawerOpen = false">
                        <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-ink text-sm font-medium text-white">TZ</span>
                        <span>
                            <span class="block text-sm font-semibold text-ink">TAPZY</span>
                            <span class="block text-xs font-medium text-muted">Super Admin</span>
                        </span>
                    </RouterLink>
                    <button type="button" class="flex h-10 w-10 items-center justify-center rounded-xl border border-line bg-white text-muted" aria-label="Tutup menu" @click="drawerOpen = false">
                        <svg viewBox="0 0 24 24" fill="none" class="h-5 w-5" aria-hidden="true">
                            <path d="m6 6 12 12M18 6 6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                        </svg>
                    </button>
                </div>

                <nav class="mt-6 space-y-1">
                    <RouterLink
                        v-for="item in navigation"
                        :key="item.name"
                        :to="{ name: item.name }"
                        class="flex items-center gap-3 rounded-2xl px-3 py-3 text-sm font-semibold text-muted transition hover:bg-brand-50 hover:text-brand-700"
                        :class="isActive(item.name) ? 'bg-brand-50 text-brand-700' : ''"
                        @click="drawerOpen = false"
                    >
                        <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-canvas text-brand-600">
                            <svg viewBox="0 0 24 24" fill="none" class="h-4 w-4" aria-hidden="true">
                                <path :d="item.icon" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </span>
                        {{ item.label }}
                    </RouterLink>
                </nav>

                <div class="mt-auto rounded-2xl border border-line bg-canvas p-4">
                    <p class="text-xs font-bold uppercase tracking-wide text-muted">Akun</p>
                    <p class="mt-1 text-sm font-bold text-ink">{{ user?.name ?? 'Super Admin' }}</p>
                    <button class="mt-3 inline-flex min-h-10 w-full items-center justify-center rounded-xl border border-line bg-white px-3 text-sm font-bold text-ink transition hover:bg-brand-50 disabled:opacity-60" :disabled="loggingOut" @click="signOut">
                        {{ loggingOut ? 'Keluar…' : 'Keluar' }}
                    </button>
                </div>
            </aside>
        </div>
    </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router';
import { getCurrentUser, logout } from '../api';

const router = useRouter();
const route = useRoute();
const user = ref(null);
const loggingOut = ref(false);
const drawerOpen = ref(false);

const navigation = [
    { name: 'admin-dashboard', label: 'Ringkasan', icon: 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 0 0 1 1h3m10-11l2 2m-2-2v10a1 1 0 0 0-1 1h-3m-6 0a1 1 0 0 0 1-1v-4a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1v4a1 1 0 0 0 1 1m-6 0h6' },
    { name: 'admin-stores', label: 'Toko', icon: 'M3 21h18M5 21V7l7-4 7 4v14M9 9h.01M9 13h.01M9 17h.01M15 9h.01M15 13h.01M15 17h.01' },
    { name: 'admin-merchants', label: 'Merchant', icon: 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 7a4 4 0 1 0 0 .01M22 11l-3 3-2-2' },
    { name: 'admin-nfc-cards', label: 'Kartu NFC', icon: 'M4 7a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7Zm0 3h16' },
    { name: 'admin-subscriptions', label: 'Langganan', icon: 'M4 6a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6Zm0 4h16M8 15h3' },
    { name: 'admin-subscription-payments', label: 'Pembayaran', icon: 'M6 3h12v18l-3-2-3 2-3-2-3 2V3Zm3 5h6M9 12h6M9 16h4' },
    { name: 'admin-subscription-plans', label: 'Paket', icon: 'M3 7h18M5 7v13h14V7M8 7V4h8v3M9 12h6M9 16h4' },
    { name: 'admin-notifications', label: 'Peringatan', icon: 'M12 9v4m0 4h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z' },
];

function isActive(name) {
    return route.name === name;
}

onMounted(async () => {
    try {
        user.value = await getCurrentUser();
    } catch {
        await router.replace({ name: 'admin-login', query: { reason: 'session' } });
    }
});

async function signOut() {
    loggingOut.value = true;
    try {
        await logout();
    } catch {
        // Return to login even if session endpoint is unavailable.
    } finally {
        await router.replace({ name: 'admin-login' });
        loggingOut.value = false;
    }
}
</script>
