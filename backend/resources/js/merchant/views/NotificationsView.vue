<template>
    <section class="mx-auto max-w-2xl">
        <div class="mb-4 flex items-center gap-3">
            <RouterLink to="/profile" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-line bg-white text-muted hover:bg-canvas hover:text-ink" aria-label="Kembali ke akun">
                <AppIcon name="arrow-left" size="sm" />
            </RouterLink>
            <div class="min-w-0 flex-1">
                <p class="merchant-eyebrow">AKUN</p>
                <h1 class="merchant-page-title mt-0.5">Notifikasi</h1>
            </div>
            <span v-if="unreadCount" class="shrink-0 rounded-full bg-brand-600 px-2.5 py-1 text-[0.6875rem] font-extrabold text-white">{{ unreadCount }} baru</span>
        </div>

        <p v-if="error" role="alert" class="mb-3 rounded-2xl border border-brand-200 bg-brand-50 p-3 text-sm text-brand-700">
            {{ error }}
            <button type="button" class="ml-1 font-bold underline" @click="load">Coba lagi</button>
        </p>

        <div v-if="loading" class="space-y-2.5">
            <div v-for="index in 3" :key="index" class="merchant-card h-28 merchant-skeleton" />
        </div>

        <div v-else-if="!items.length" class="merchant-card px-5 py-9 text-center">
            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-canvas text-stone-400">
                <AppIcon name="bell" size="lg" />
            </span>
            <h2 class="mt-3 text-base font-bold text-ink">Belum ada notifikasi</h2>
            <p class="mx-auto mt-1 max-w-xs text-sm leading-6 text-muted">Informasi penting dari admin TAPZY akan muncul di sini.</p>
        </div>

        <div v-else class="space-y-2.5">
            <article v-for="item in items" :key="item.id" class="merchant-card p-4" :class="!item.is_read ? 'border-info-200 bg-info-50/40' : ''">
                <div class="flex items-start gap-3">
                    <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-xl" :class="item.is_read ? 'bg-canvas text-stone-500' : 'bg-info-100 text-info-700'">
                        <AppIcon name="bell" size="sm" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-start justify-between gap-2">
                            <h2 class="text-sm font-bold leading-5 text-ink">{{ item.title }}</h2>
                            <span v-if="!item.is_read" class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-brand-600" aria-label="Belum dibaca" />
                        </div>
                        <p class="mt-1 text-sm leading-6 text-stone-600">{{ item.body }}</p>
                        <RouterLink v-if="item.type?.startsWith('subscription')" to="/subscription" class="mt-2 inline-flex items-center gap-1 rounded-lg bg-white px-2.5 py-1.5 text-[0.6875rem] font-bold text-brand-700 ring-1 ring-brand-200">
                            <AppIcon name="wallet" size="xs" /> Buka langganan
                        </RouterLink>
                        <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                            <p class="text-[0.6875rem] text-muted">{{ item.store_name }} · {{ format(item.sent_at) }}</p>
                            <button v-if="!item.is_read" type="button" class="rounded-lg bg-white px-2.5 py-1.5 text-[0.6875rem] font-bold text-info-700 ring-1 ring-info-200 disabled:opacity-55" :disabled="busyId === item.id" @click="markRead(item)">
                                {{ busyId === item.id ? 'Menyimpan...' : 'Tandai dibaca' }}
                            </button>
                            <span v-else class="inline-flex items-center gap-1 text-[0.6875rem] font-semibold text-stone-400"><AppIcon name="check" size="xs" /> Dibaca</span>
                        </div>
                    </div>
                </div>
            </article>
        </div>
    </section>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { errorMessage, listNotifications, markNotificationRead } from '../api';
import AppIcon from '../components/AppIcon.vue';
import { useToast } from '../toast';

const toast = useToast();
const items = ref([]);
const loading = ref(true);
const error = ref('');
const unreadCount = ref(0);
const busyId = ref(null);

async function load() {
    loading.value = true;

    try {
        const response = await listNotifications();
        items.value = response.data ?? [];
        unreadCount.value = response.unread_count ?? 0;
        error.value = '';
    } catch (exception) {
        error.value = errorMessage(exception);
    } finally {
        loading.value = false;
    }
}

async function markRead(item) {
    if (busyId.value) return;

    busyId.value = item.id;

    try {
        const changed = await markNotificationRead(item.id);
        items.value = items.value.map((entry) => (entry.id === changed.id ? changed : entry));
        unreadCount.value = Math.max(0, unreadCount.value - 1);
        toast.success('Notifikasi ditandai sudah dibaca.');
    } catch (exception) {
        error.value = errorMessage(exception);
        toast.error(error.value);
    } finally {
        busyId.value = null;
    }
}

function format(value) {
    return value ? new Date(value).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) : '—';
}

onMounted(load);
</script>
