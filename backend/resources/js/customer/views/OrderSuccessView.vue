<template>
    <AppShell>
        <LoadingState v-if="loading && !tracking" />

        <ErrorState
            v-else-if="trackingError && !tracking"
            :message="trackingError"
            @retry="loadTracking"
        />

        <section
            v-else-if="notFound"
            class="rounded-3xl border border-line bg-white p-6 text-center shadow-card"
        >
            <h1 class="text-lg font-extrabold text-ink">Antrean tidak ditemukan</h1>
            <p class="mt-2 text-sm leading-6 text-muted">Tautan antrean tidak valid atau sudah tidak tersedia.</p>
        </section>

        <template v-else>
            <CustomerQueueStatusCard
                :status="tracking?.status ?? 'waiting'"
                :formatted-number="queueLabel"
                :waiting-ahead="tracking?.waiting_ahead ?? 0"
                :estimated-wait-minutes="tracking?.estimated_wait_minutes"
                :session-active="Boolean(tracking?.session?.is_active)"
                :order="order"
            />


            <p v-if="trackingError" class="mt-3 rounded-2xl bg-warning-50 px-4 py-3 text-sm leading-5 text-warning-700" role="alert">
                {{ trackingError }}
                <button type="button" class="ml-1 font-bold underline underline-offset-2" @click="loadTracking">
                    Coba lagi
                </button>
            </p>

            <section v-if="tracking" class="mt-4 rounded-3xl border border-line bg-white p-4 shadow-card">
                <h2 class="text-sm font-extrabold text-ink">Detail antrean</h2>
                <dl class="mt-3 grid grid-cols-2 gap-3 text-sm">
                    <div class="rounded-2xl bg-canvas p-3">
                        <dt class="text-xs font-bold text-muted">Menunggu di depan</dt>
                        <dd class="mt-1 font-extrabold text-ink">{{ tracking.waiting_ahead }}</dd>
                    </div>
                    <div class="rounded-2xl bg-canvas p-3">
                        <dt class="text-xs font-bold text-muted">Sesi antrean</dt>
                        <dd class="mt-1 font-extrabold text-ink">{{ tracking.session?.session_code ?? '—' }}</dd>
                    </div>
                    <div class="col-span-2 rounded-2xl bg-canvas p-3">
                        <dt class="text-xs font-bold text-muted">Tanggal sesi</dt>
                        <dd class="mt-1 font-extrabold text-ink">{{ tracking.session?.session_date ?? '—' }}</dd>
                    </div>
                </dl>
            </section>

            <p v-if="tracking?.status === 'completed'" class="mt-4 rounded-2xl bg-success-50 px-4 py-3 text-sm font-bold text-success-700" role="status">
                Antrean Anda sudah selesai. Anda dapat mengambil antrean baru dari katalog toko.
            </p>
            <p v-else-if="tracking?.status === 'cancelled'" class="mt-4 rounded-2xl bg-canvas px-4 py-3 text-sm font-bold text-muted" role="status">
                Antrean ini dibatalkan. Anda dapat mengambil antrean baru dari katalog toko.
            </p>

            <section v-if="order" class="mt-4 rounded-3xl border border-line bg-white p-4 shadow-card">
                <h2 class="text-sm font-extrabold text-ink">Rincian pesanan</h2>
                <ul class="mt-3 divide-y divide-line">
                    <li v-for="(item, index) in order.items" :key="index" class="py-3 first:pt-0 last:pb-0">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-sm font-bold text-ink">{{ item.product_name }}</p>
                                <p class="mt-0.5 text-xs text-muted">{{ item.quantity }} × {{ formatRupiah(item.unit_price) }}</p>
                                <p v-if="item.notes" class="mt-1 text-xs leading-5 text-warning-700">Catatan: {{ item.notes }}</p>
                            </div>
                            <span class="shrink-0 text-sm font-bold text-ink">{{ formatRupiah(item.subtotal) }}</span>
                        </div>
                    </li>
                </ul>
                <div class="mt-3 flex items-center justify-between gap-3 border-t border-line pt-3">
                    <span class="text-sm font-bold text-ink">Total</span>
                    <span class="text-lg font-extrabold text-success-700">{{ formatRupiah(order.total_price) }}</span>
                </div>
            </section>

            <div class="mt-4 space-y-2">
                <button
                    v-if="canCancel"
                    type="button"
                    class="inline-flex min-h-11 w-full items-center justify-center rounded-2xl border border-rose-200 bg-rose-50 px-4 text-sm font-bold text-rose-700 transition hover:bg-rose-100 disabled:cursor-not-allowed disabled:opacity-60"
                    :disabled="canceling"
                    @click="cancelQueue"
                >
                    {{ canceling ? 'Membatalkan...' : 'Batalkan Antrean' }}
                </button>

                <RouterLink
                    v-if="storeToken"
                    :to="{ name: 'store', params: { token: storeToken } }"
                    class="inline-flex min-h-11 w-full items-center justify-center rounded-2xl border border-line bg-white px-4 text-sm font-bold text-ink transition hover:bg-canvas"
                >
                    {{ tracking && ['completed', 'cancelled'].includes(tracking.status) ? 'Ambil antrean baru' : 'Kembali ke toko' }}
                </RouterLink>
                <p v-else-if="tracking && ['completed', 'cancelled'].includes(tracking.status)" class="rounded-2xl bg-canvas px-4 py-3 text-sm text-muted">
                    Pindai NFC atau QR toko kembali untuk mengambil antrean baru.
                </p>

                <RouterLink
                    v-if="canOrderMore"
                    :to="{ name: 'menu', params: { token: storeToken } }"
                    class="inline-flex min-h-11 w-full items-center justify-center rounded-2xl bg-brand-600 px-4 text-sm font-bold text-white transition hover:bg-brand-700"
                >
                    Pesan menu
                </RouterLink>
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
const order = computed(() => storedOrder.value?.order ?? null);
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
const statusLabels = { waiting: 'MENUNGGU', called: 'NOMOR KAMU DIPANGGIL', in_service: 'SEDANG DILAYANI', skipped: 'ANTREAN DILEWATI', completed: 'ANTREAN SELESAI', cancelled: 'ANTREAN DIBATALKAN' };
const statusLabel = computed(() => statusLabels[tracking.value?.status] ?? 'Memuat status');
const waitingAheadLabel = computed(() => `${tracking.value?.waiting_ahead ?? 0} antrean di depan`);
const estimateLabel = computed(() => (
    tracking.value?.status === 'waiting'
    && tracking.value?.session?.is_active
    && tracking.value?.estimated_wait_minutes != null
        ? `Estimasi ${tracking.value.estimated_wait_minutes} menit`
        : ''
));
const canCancel = computed(() => ['waiting', 'called'].includes(tracking.value?.status));
const canOrderMore = computed(() => !order.value && hasContext.value
    && queueContext.value.ordering_mode === 'queue_and_order'
    && !isTerminalQueueStatus(tracking.value?.status));

function isTerminal(status) { return isTerminalQueueStatus(status); }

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

<style scoped>
.queue-called-pulse {
    animation: queue-called-pulse 1.4s ease-in-out infinite;
}

@keyframes queue-called-pulse {
    0%, 100% { transform: scale(1); }
    50% { transform: scale(1.07); }
}

@media (prefers-reduced-motion: reduce) {
    .queue-called-pulse { animation: none; }
}
</style>
