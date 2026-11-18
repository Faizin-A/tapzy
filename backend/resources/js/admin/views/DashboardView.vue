<template>
    <section>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="text-sm font-medium text-muted">TAPZY / Admin</p>
                <h1 class="mt-1 text-2xl font-bold text-ink">Ringkasan platform</h1>
                <p class="mt-2 text-sm text-muted">Pantau toko dan masa aktifnya dari satu tempat.</p>
            </div>
            <button class="rounded-lg border border-line bg-white px-4 py-2 text-sm font-medium hover:bg-canvas" :disabled="loading" @click="load">
                {{ loading ? 'Memuat…' : 'Muat ulang' }}
            </button>
        </div>

        <p v-if="error" role="alert" class="mt-5 rounded-lg bg-rose-50 p-3 text-sm text-rose-700">{{ error }}</p>
        <div class="mt-6 grid gap-4 sm:grid-cols-3">
            <article class="rounded-xl border border-line bg-white p-5 shadow-sm">
                <p class="text-sm text-muted">Total toko</p>
                <p class="mt-2 text-3xl font-bold">{{ stats.total }}</p>
            </article>
            <article class="rounded-xl border border-line bg-white p-5 shadow-sm">
                <p class="text-sm text-muted">Toko kedaluwarsa</p>
                <p class="mt-2 text-3xl font-bold">{{ stats.expired }}</p>
            </article>
            <article class="rounded-xl border border-line bg-white p-5 shadow-sm">
                <p class="text-sm text-muted">Segera kedaluwarsa</p>
                <p class="mt-2 text-3xl font-bold">{{ stats.expiring }}</p>
            </article>
        </div>

        <section class="mt-6 rounded-xl border border-line bg-white p-5 shadow-sm">
            <div class="flex items-center justify-between gap-3">
                <h2 class="font-semibold text-ink">Toko terbaru</h2>
                <RouterLink :to="{ name: 'admin-stores' }" class="text-sm font-medium text-ink underline">Semua toko</RouterLink>
            </div>
            <div v-if="loading" class="py-8 text-center text-sm text-muted">Memuat data toko…</div>
            <div v-else-if="stores.length === 0" class="py-8 text-center text-sm text-muted">Belum ada data toko.</div>
            <div v-else class="mt-4 divide-y divide-stone-100">
                <div v-for="store in stores" :key="store.id" class="flex flex-wrap items-center justify-between gap-2 py-3">
                    <div><p class="font-medium text-ink">{{ store.name }}</p><p class="text-xs text-muted">/{{ store.slug }}</p></div>
                    <span :class="store.is_active && !store.is_expired ? 'bg-success-50 text-success-800' : 'bg-canvas text-muted'" class="rounded-full px-2.5 py-1 text-xs font-medium">
                        {{ store.is_expired ? 'Kedaluwarsa' : store.is_active ? 'Aktif' : 'Nonaktif' }}
                    </span>
                </div>
            </div>
        </section>

        <section class="mt-6 grid gap-4 sm:grid-cols-2">
            <RouterLink :to="{ name: 'admin-stores' }" class="rounded-xl border border-line bg-white p-5 shadow-sm hover:border-line">
                <h2 class="font-semibold">Manajemen toko</h2><p class="mt-1 text-sm text-muted">Lihat toko, daftarkan toko, dan kelola status.</p>
            </RouterLink>
            <RouterLink :to="{ name: 'admin-nfc-cards' }" class="rounded-xl border border-line bg-white p-5 shadow-sm hover:border-line">
                <h2 class="font-semibold">Kartu NFC</h2><p class="mt-1 text-sm text-muted">Terbitkan kartu, salin URL satu kali, dan atur status.</p>
            </RouterLink>
        </section>
    </section>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { errorMessage, getExpiryAlerts, listStores } from '../api';

const loading = ref(true);
const error = ref('');
const stores = ref([]);
const stats = ref({ total: 0, expired: 0, expiring: 0 });

async function load() {
    loading.value = true;
    error.value = '';
    try {
        const [storePage, alerts] = await Promise.all([
            listStores({ per_page: 5 }),
            getExpiryAlerts({ per_page: 1 }),
        ]);
        stores.value = storePage.data ?? [];
        stats.value = {
            total: storePage.meta?.total ?? stores.value.length,
            expired: alerts.expired?.meta?.total ?? 0,
            expiring: alerts.expiring?.meta?.total ?? 0,
        };
    } catch (failure) {
        error.value = errorMessage(failure);
    } finally {
        loading.value = false;
    }
}

onMounted(load);
</script>
