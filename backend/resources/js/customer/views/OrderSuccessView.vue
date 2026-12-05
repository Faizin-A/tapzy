<template>
    <AppShell :store-name="storeName">
        <LoadingState v-if="loading && !tracking" />

        <ErrorState
            v-else-if="trackingError && !tracking"
            :message="trackingError"
            @retry="loadTracking"
        />

        <section v-else-if="notFound" class="px-4 py-8 text-center">
            <p class="text-sm font-extrabold text-ink">Antrean tidak ditemukan</p>
            <p class="mt-1.5 text-sm leading-6 text-muted">Tautan antrean tidak valid atau sudah tidak tersedia.</p>
        </section>

        <template v-else-if="tracking?.status === 'completed'">
            <div class="flex flex-1 flex-col items-center justify-center px-4 py-10">
                <div class="w-full max-w-[320px] rounded-2xl border border-line bg-white px-6 py-10 text-center shadow-card">
                    <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-success-100">
                        <svg viewBox="0 0 24 24" fill="none" class="h-8 w-8 text-success-600" aria-hidden="true"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </div>
                    <p class="mt-5 text-lg font-bold uppercase tracking-wide text-ink">TRANSAKSI SELESAI</p>
                </div>
            </div>

            <div v-if="order" class="border-t-2 border-stone-200 px-4 py-4">
                <div class="mb-4 rounded-xl px-4 py-3" :class="paymentStatus === 'paid' ? 'border border-success-200 bg-success-50' : 'border border-warning-300 bg-warning-50'">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-xs font-extrabold uppercase tracking-wide" :class="paymentStatus === 'paid' ? 'text-success-800' : 'text-warning-900'">
                            {{ paymentStatus === 'paid' ? 'SUDAH BAYAR' : 'BELUM BAYAR' }}
                        </p>
                        <span class="rounded-full px-2.5 py-1 text-[10px] font-extrabold" :class="paymentStatus === 'paid' ? 'bg-success-600 text-white' : 'bg-warning-200 text-warning-900'">{{ paymentStatus === 'paid' ? 'LUNAS' : 'MENUNGGU PEMBAYARAN' }}</span>
                    </div>
                    <p v-if="paymentStatus === 'unpaid'" class="mt-1 text-sm font-bold leading-5 text-warning-900">Silakan bayar ke kasir sebelum pesanan dipanggil.</p>
                </div>
                <h3 class="text-xs font-bold uppercase tracking-wide text-muted">RINCIAN PESANAN</h3>
                <ul class="mt-3">
                    <li v-for="(item, index) in order.items" :key="index" class="border-b border-stone-100 py-3">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold leading-5 text-ink">{{ item.product_name }}</p>
                                <p class="mt-0.5 text-xs text-muted">{{ item.quantity }} x {{ formatRupiah(item.unit_price) }}</p>
                                <p v-if="item.notes" class="mt-1 text-xs font-bold text-warning-700">{{ item.notes }}</p>
                            </div>
                            <span class="shrink-0 text-sm font-bold text-ink">{{ formatRupiah(item.subtotal) }}</span>
                        </div>
                    </li>
                </ul>
                <div class="mt-3 flex items-center justify-between border-t-2 border-ink pt-3">
                    <span class="text-sm font-extrabold uppercase text-ink">TOTAL</span>
                    <span class="text-lg font-bold tabular-nums text-success-700">{{ formatRupiah(order.total_price) }}</span>
                </div>
            </div>

            <div class="px-4 pb-5">
                <RouterLink
                    v-if="storeToken"
                    :to="{ name: 'store', params: { token: storeToken } }"
                    class="flex min-h-[44px] w-full items-center justify-center rounded-xl border border-line bg-white text-sm font-semibold text-ink transition-colors hover:bg-stone-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2"
                >AMBIL ANTREAN BARU</RouterLink>
                <p v-else class="text-center text-sm text-muted">
                    Pindai NFC atau QR toko kembali untuk mengambil antrean baru.
                </p>
            </div>
        </template>

        <template v-else-if="tracking?.status === 'cancelled'">
            <div class="flex flex-1 flex-col items-center justify-center px-4 py-10">
                <div class="w-full max-w-[320px] rounded-2xl border border-line bg-white px-6 py-10 text-center shadow-card">
                    <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-rose-100">
                        <svg viewBox="0 0 24 24" fill="none" class="h-8 w-8 text-rose-600" aria-hidden="true"><path d="m15 9-6 6m0-6 6 6M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Z" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </div>
                    <p class="mt-5 text-lg font-bold uppercase tracking-wide text-ink">ANTREAN DIBATALKAN</p>
                    <p class="mt-2 text-sm text-muted">Nomor antrean {{ queueLabel }} telah dibatalkan.</p>
                </div>
            </div>

            <div class="px-4 pb-5">
                <RouterLink
                    v-if="storeToken"
                    :to="{ name: 'store', params: { token: storeToken } }"
                    class="flex min-h-[44px] w-full items-center justify-center rounded-xl border border-line bg-white text-sm font-semibold text-ink transition-colors hover:bg-stone-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2"
                >AMBIL ANTREAN BARU</RouterLink>
                <p v-else class="text-center text-sm text-muted">
                    Pindai NFC atau QR toko kembali untuk mengambil antrean baru.
                </p>
            </div>
        </template>

        <template v-else>
            <CustomerQueueStatusCard
                :status="tracking?.status ?? 'waiting'"
                :formatted-number="queueLabel"
                :currently-serving="tracking?.session?.currently_serving ?? '—'"
                :waiting-ahead="tracking?.waiting_ahead"
                :estimated-wait-minutes="tracking?.estimated_wait_minutes"
                :session-active="Boolean(tracking?.session?.is_active)"
            >
                <template #action>
                    <button
                        v-if="canCancel && tracking?.status === 'waiting'"
                        type="button"
                        class="mt-3 min-h-[40px] rounded-lg border border-rose-300 bg-white px-3.5 text-xs font-bold text-rose-700 transition-colors hover:bg-rose-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60"
                        :disabled="canceling"
                        @click="cancelQueue"
                    >{{ canceling ? 'Membatalkan...' : 'Batalkan antrean' }}</button>
                </template>
            </CustomerQueueStatusCard>

            <section v-if="order" class="mx-4 mt-4 mb-4 rounded-2xl border px-4 py-3 sm:mx-6" :class="paymentStatus === 'paid' ? 'border-success-200 bg-success-50' : 'border-warning-300 bg-warning-50'" role="status" aria-live="polite">
                <div class="flex items-center gap-3">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl" :class="paymentStatus === 'paid' ? 'bg-success-100 text-success-700' : 'bg-warning-100 text-warning-800'">
                        <svg v-if="paymentStatus === 'paid'" viewBox="0 0 24 24" fill="none" class="h-5 w-5" aria-hidden="true"><path d="m5 12 4 4L19 6" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" /></svg>
                        <svg v-else viewBox="0 0 24 24" fill="none" class="h-5 w-5" aria-hidden="true"><path d="M12 8v4l2.5 2.5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg>
                    </span>
                    <div>
                        <p class="text-sm font-black" :class="paymentStatus === 'paid' ? 'text-success-800' : 'text-warning-900'">{{ paymentStatus === 'paid' ? 'SUDAH BAYAR' : 'SILAHKAN BAYAR KE KASIR' }}</p>
                        <p class="mt-0.5 text-xs leading-5" :class="paymentStatus === 'paid' ? 'text-success-700' : 'text-warning-800'">{{ paymentStatus === 'paid' ? 'Pembayaran sudah ditandai oleh kasir.' : 'Pesanan akan dipanggil setelah kasir menandai pembayaran.' }}</p>
                    </div>
                </div>
            </section>

            <div
                v-if="isBeingServed"
                class="bg-success-50 px-4 py-3 text-center"
            >
                <p class="text-xs font-bold leading-5 text-success-800">
                    Nomor antrean kamu sedang dipanggil / dilayani oleh petugas.
                </p>
            </div>

            <p v-if="trackingError" class="bg-warning-50 px-4 py-3 text-sm leading-5 text-warning-700" role="alert">
                {{ trackingError }}
                <button type="button" class="ml-1 font-bold underline underline-offset-2" @click="loadTracking">
                    Coba lagi
                </button>
            </p>

            <div class="bg-ink px-4 py-3">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-extrabold uppercase tracking-wide text-white">DAFTAR ANTRIAN</h2>
                        <p class="mt-0.5 text-[10px] font-bold text-white/60">*Pantau Status Antrian Secara Otomatis &amp; Real Time</p>
                    </div>
                    <button
                        type="button"
                        class="flex h-8 w-8 items-center justify-center rounded-lg bg-white/10 text-white transition-colors hover:bg-white/15 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white/70 active:bg-white/20"
                        aria-label="Refresh"
                        @click="loadTracking"
                    >
                        <svg viewBox="0 0 24 24" fill="none" class="h-4 w-4" aria-hidden="true"><path d="M1 4v6h6M23 20v-6h-6" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M20.49 9A9 9 0 0 0 5.64 5.64L1 10m22 4-4.64 4.36A9 9 0 0 1 3.51 15" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </button>
                </div>
            </div>

            <div v-if="tracking?.queue_list?.length" class="flex-1">
                <div
                    v-for="q in tracking.queue_list"
                    :key="q.formatted_number"
                    class="flex items-center justify-between gap-3 border-b border-line px-4 py-3"
                    :class="q.formatted_number === queueLabel ? (tracking?.status === 'called' ? 'bg-success-50' : 'bg-info-50') : ''"
                >
                    <div class="flex items-center gap-3">
                        <span
                            class="text-sm font-extrabold"
                            :class="q.formatted_number === queueLabel ? (tracking?.status === 'called' ? 'text-success-800' : 'text-info-700') : 'text-ink'"
                        >{{ q.formatted_number }}</span>
                        <span
                            class="text-sm font-bold"
                            :class="q.formatted_number === queueLabel ? (tracking?.status === 'called' ? 'text-success-800' : 'text-info-700') : 'text-muted'"
                        >{{ q.customer_name || '-' }}</span>
                    </div>
                    <span
                        class="rounded-md px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide"
                        :class="queueItemBadgeClass(q.status)"
                    >{{ queueItemBadgeText(q.status) }}</span>
                </div>
            </div>

            <div v-if="order" class="border-t-2 border-stone-200 px-4 py-4">
                <button
                    type="button"
                    class="flex min-h-[44px] w-full items-center justify-between rounded-xl border border-line bg-white px-3.5 text-left text-xs font-bold text-ink transition-colors hover:bg-stone-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2"
                    :aria-expanded="showOrderDetails"
                    @click="showOrderDetails = !showOrderDetails"
                >
                    <span>{{ showOrderDetails ? 'Sembunyikan rincian pesanan kamu' : 'Rincian Pesanan Kamu' }}</span>
                    <svg viewBox="0 0 24 24" fill="none" class="h-4 w-4 text-muted transition-transform" :class="showOrderDetails ? 'rotate-180' : ''" aria-hidden="true">
                        <path d="m6 9 6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </button>
                <div v-if="showOrderDetails" class="mt-3">
                    <h3 class="text-xs font-bold uppercase tracking-wide text-muted">RINCIAN PESANAN</h3>
                    <ul class="mt-3">
                        <li v-for="(item, index) in order.items" :key="index" class="border-b border-stone-100 py-3">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold leading-5 text-ink">{{ item.product_name }}</p>
                                    <p class="mt-0.5 text-xs text-muted">{{ item.quantity }} x {{ formatRupiah(item.unit_price) }}</p>
                                    <p v-if="item.notes" class="mt-1 text-xs font-bold text-warning-700">{{ item.notes }}</p>
                                </div>
                                <span class="shrink-0 text-sm font-bold text-ink">{{ formatRupiah(item.subtotal) }}</span>
                            </div>
                        </li>
                    </ul>
                    <div class="mt-3 flex items-center justify-between border-t-2 border-ink pt-3">
                        <span class="text-sm font-extrabold uppercase text-ink">TOTAL</span>
                        <span class="text-lg font-extrabold text-ink">{{ formatRupiah(order.total_price) }}</span>
                    </div>
                </div>
            </div>

            <div class="space-y-2 px-4 pb-5">
                <RouterLink
                    v-if="canOrderMore"
                    :to="{ name: 'menu', params: { token: storeToken } }"
                    class="flex min-h-[44px] w-full items-center justify-center rounded-xl bg-info-600 text-sm font-bold uppercase text-white transition-colors hover:bg-info-700 active:bg-info-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-info-600 focus-visible:ring-offset-2"
                >PESAN MENU</RouterLink>
                <RouterLink
                    v-if="storeToken"
                    :to="{ name: 'store', params: { token: storeToken } }"
                    class="flex min-h-[44px] w-full items-center justify-center rounded-xl border border-line bg-white text-sm font-semibold text-ink transition-colors hover:bg-stone-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2"
                >KEMBALI KE TOKO</RouterLink>
            </div>
        </template>
    </AppShell>
</template>

<script setup>
import { computed, inject, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import api, { getErrorMessage, isNotFound, isRequestCanceled } from '../api';
import AppShell from '../components/AppShell.vue';
import CustomerQueueStatusCard from '../components/CustomerQueueStatusCard.vue';
import ErrorState from '../components/ErrorState.vue';
import LoadingState from '../components/LoadingState.vue';
import { formatRupiah } from '../format';
import { getOrder, getQueueContext } from '../storage';
import { sha256Hex } from '../../realtime/hash';
import { isQueueRealtimeReady, isTerminalQueueStatus } from '../queueState';

const route = useRoute();
const accessToken = computed(() => String(route.params.accessToken ?? ''));
const queueContext = ref(null);
const storedOrder = ref(null);
const order = computed(() => tracking.value ? (tracking.value.order ?? null) : (storedOrder.value?.order ?? null));
const paymentStatus = computed(() => order.value?.payment_status ?? 'unpaid');
const showOrderDetails = ref(false);
const loading = ref(true);
const tracking = ref(null);
const trackingError = ref(null);
const notFound = ref(false);
const componentMounted = ref(false);
const pollInFlight = ref(false);
const refreshPending = ref(false);
const generationId = ref(0);
const realtime = inject('realtime', null);
const realtimeStatus = ref('disconnected');
const realtimeSubscriptionActive = ref(false);
const canceling = ref(false);
let pollTimer = null;
let abortController = null;
let refreshTimer = null;
let realtimeSubscription = null;
let stopRealtimeStatusWatch = null;
let stopRealtimeSubscriptionWatch = null;

const hasContext = computed(() => queueContext.value?.access_token === accessToken.value);
const storeToken = computed(() => storedOrder.value?.store_token ?? (hasContext.value ? queueContext.value.store_token : ''));
const storeName = computed(() => tracking.value?.store?.name ?? storedOrder.value?.store_name ?? (hasContext.value ? queueContext.value.store_name : null) ?? 'Toko');
const queueLabel = computed(() => tracking.value?.formatted_number ?? storedOrder.value?.queue_number ?? (hasContext.value ? queueContext.value.formatted_number : null) ?? '—');
const canCancel = computed(() => ['waiting', 'called'].includes(tracking.value?.status));
const isBeingServed = computed(() => ['in_service', 'called'].includes(tracking.value?.status));
const canOrderMore = computed(() => !order.value && hasContext.value
    && queueContext.value.ordering_mode === 'queue_and_order'
    && !isTerminalQueueStatus(tracking.value?.status));

function isTerminal(status) { return isTerminalQueueStatus(status); }

function queueItemBadgeClass(status) {
    switch (status) {
        case 'skipped': return 'bg-warning-100 text-warning-800';
        case 'in_service':
        case 'called': return 'bg-success-100 text-success-800';
        case 'completed': return 'bg-stone-100 text-muted';
        case 'cancelled': return 'bg-rose-100 text-rose-800';
        default: return 'bg-stone-900 text-white';
    }
}

function queueItemBadgeText(status) {
    switch (status) {
        case 'skipped': return 'DILEWATI';
        case 'in_service':
        case 'called': return 'DILAYANI';
        case 'completed': return 'SELESAI';
        case 'cancelled': return 'DIBATALKAN';
        default: return 'MENUNGGU';
    }
}

function isCurrentRequest(token, requestGeneration) {
    return componentMounted.value
        && requestGeneration === generationId.value
        && token === accessToken.value;
}

function abortTrackingRequest() {
    abortController?.abort();
    abortController = null;
    pollInFlight.value = false;
}

function stopRealtimeSubscription() {
    stopRealtimeSubscriptionWatch?.();
    stopRealtimeSubscriptionWatch = null;
    realtimeSubscription?.unsubscribe?.();
    realtimeSubscription = null;
    realtimeSubscriptionActive.value = false;
}

function scheduleTrackingRefresh() {
    if (!componentMounted.value || isTerminal(tracking.value?.status)) return;
    if (pollInFlight.value) {
        refreshPending.value = true;
        return;
    }

    if (refreshTimer !== null) window.clearTimeout(refreshTimer);
    refreshTimer = window.setTimeout(() => {
        refreshTimer = null;
        if (!isTerminal(tracking.value?.status)) {
            loadTracking(accessToken.value, generationId.value);
        }
    }, 150);
}

function syncRealtimeState() {
    if (isTerminal(tracking.value?.status)) {
        stopPolling();
        stopRealtimeSubscription();
        return;
    }

    const subscribed = isQueueRealtimeReady(realtimeStatus.value, realtimeSubscriptionActive.value);
    if (subscribed) {
        stopPolling();
        scheduleTrackingRefresh();
    } else {
        startPolling();
    }
}

async function subscribeToQueueUpdates(token, requestGeneration) {
    if (!realtime || !token) return;

    try {
        const publicTokenHash = await sha256Hex(token);
        if (!isCurrentRequest(token, requestGeneration) || isTerminal(tracking.value?.status)) return;

        realtimeSubscription = realtime.subscribePublic(
            `public-stores.${publicTokenHash}.queue-updates`,
            '.queue.changed',
            scheduleTrackingRefresh,
        );
        stopRealtimeSubscriptionWatch = watch(realtimeSubscription.active, (active) => {
            realtimeSubscriptionActive.value = active;
            syncRealtimeState();
        }, { immediate: true });
    } catch {
        syncRealtimeState();
    }
}

function resetForToken(token) {
    generationId.value += 1;
    abortTrackingRequest();
    stopPolling();
    stopRealtimeSubscription();
    showOrderDetails.value = false;
    refreshPending.value = false;
    tracking.value = null;
    trackingError.value = null;
    notFound.value = false;
    loading.value = Boolean(token);
    queueContext.value = getQueueContext();
    storedOrder.value = token ? getOrder(token) : null;

    if (!token) {
        loading.value = false;
        return;
    }

    const requestGeneration = generationId.value;
    startPolling();
    loadTracking(token, requestGeneration);
    subscribeToQueueUpdates(token, requestGeneration);
}

async function loadTracking(token = accessToken.value, requestGeneration = generationId.value) {
    if (!isCurrentRequest(token, requestGeneration)) return;
    if (pollInFlight.value) {
        refreshPending.value = true;
        return;
    }
    pollInFlight.value = true;
    trackingError.value = null;
    const controller = new AbortController();
    abortController = controller;

    try {
        const result = await api.get(`/public/queues/${encodeURIComponent(token)}`, { signal: controller.signal });
        if (!isCurrentRequest(token, requestGeneration)) return;
        tracking.value = result.data?.data ?? null;
        notFound.value = false;
        document.title = `${tracking.value?.formatted_number ?? 'Antrean'} - TAPZY`;
        if (isTerminal(tracking.value?.status)) {
            stopPolling();
            stopRealtimeSubscription();
            if (refreshTimer !== null) {
                window.clearTimeout(refreshTimer);
                refreshTimer = null;
            }
        } else {
            syncRealtimeState();
        }
    } catch (requestError) {
        if (!isCurrentRequest(token, requestGeneration) || isRequestCanceled(requestError)) return;
        if (isNotFound(requestError)) {
            notFound.value = true;
            stopPolling();
            stopRealtimeSubscription();
            return;
        }
        trackingError.value = getErrorMessage(requestError);
    } finally {
        if (abortController === controller) {
            abortController = null;
            pollInFlight.value = false;
        }

        if (requestGeneration === generationId.value) loading.value = false;
        if (refreshPending.value && isCurrentRequest(token, requestGeneration)) {
            refreshPending.value = false;
            scheduleTrackingRefresh();
        }
    }
}

async function cancelQueue() {
    if (canceling.value || !canCancel.value || !accessToken.value) return;
    if (!window.confirm('Yakin ingin membatalkan antrean ini?')) return;

    canceling.value = true;
    try {
        await api.post(`/public/queues/${encodeURIComponent(accessToken.value)}/cancel`);
        await loadTracking(accessToken.value, generationId.value);
    } catch (requestError) {
        trackingError.value = getErrorMessage(requestError);
    } finally {
        canceling.value = false;
    }
}

function startPolling() {
    if (pollTimer !== null || !componentMounted.value) return;
    pollTimer = window.setInterval(() => {
        if (document.visibilityState === 'visible' && !isTerminal(tracking.value?.status)) {
            loadTracking(accessToken.value, generationId.value);
        }
    }, 10000);
}

function stopPolling() {
    if (pollTimer !== null) { window.clearInterval(pollTimer); pollTimer = null; }
}

function handleVisibilityChange() {
    if (document.visibilityState === 'visible' && !isTerminal(tracking.value?.status)) {
        startPolling();
        loadTracking(accessToken.value, generationId.value);
    }
}

watch(
    () => String(route.params.accessToken ?? ''),
    (token, previousToken) => {
        if (!componentMounted.value || token === previousToken) return;
        resetForToken(token);
    },
);

onMounted(() => {
    componentMounted.value = true;
    if (realtime) {
        stopRealtimeStatusWatch = watch(() => realtime.status.value, (status) => {
            realtimeStatus.value = status;
            syncRealtimeState();
        }, { immediate: true });
    }
    document.addEventListener('visibilitychange', handleVisibilityChange);
    resetForToken(accessToken.value);
});

onBeforeUnmount(() => {
    componentMounted.value = false;
    generationId.value += 1;
    stopPolling();
    document.removeEventListener('visibilitychange', handleVisibilityChange);
    if (refreshTimer !== null) window.clearTimeout(refreshTimer);
    stopRealtimeStatusWatch?.();
    stopRealtimeSubscription();
    abortTrackingRequest();
});
</script>
