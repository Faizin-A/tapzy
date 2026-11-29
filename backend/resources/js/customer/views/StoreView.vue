<template>
    <AppShell :store-name="store?.name ?? ''">
        <LoadingState v-if="loading" />

        <ErrorState
            v-else-if="error"
            :message="error"
            @retry="load"
        />

        <section v-else-if="notFound" class="px-4 py-8 text-center">
            <p class="text-sm font-bold text-ink">Toko tidak ditemukan</p>
            <p class="mt-2 text-sm leading-6 text-muted">
                Tautan NFC atau QR ini tidak valid, kartu tidak aktif, atau toko sedang tidak dapat diakses.
            </p>
        </section>

        <template v-else>
            <div class="grid grid-cols-3 divide-x divide-stone-200 border-b border-stone-200">
                <div class="px-3 py-4 text-center">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-muted">NOMOR</p>
                    <p class="mt-1 text-2xl font-extrabold text-ink">{{ queueStatus?.currently_serving ?? '—' }}</p>
                    <p class="mt-0.5 text-[10px] font-bold uppercase text-muted">SEDANG DILAYANI</p>
                </div>
                <div class="px-3 py-4 text-center">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-muted">MENUNGGU</p>
                    <p class="mt-1 text-2xl font-extrabold text-ink">{{ queueStatus?.waiting_count ?? 0 }}</p>
                    <p class="mt-0.5 text-[10px] font-bold uppercase text-muted">ANTRIAN LAGI</p>
                </div>
                <div class="px-3 py-4 text-center">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-muted">WAKTU</p>
                    <p class="mt-1 text-2xl font-extrabold text-ink">{{ estimatedWaitDisplay }}</p>
                    <p class="mt-0.5 text-[10px] font-bold uppercase text-muted">MENIT MENUNGGU</p>
                </div>
            </div>

            <div
                class="flex items-center justify-between gap-2 px-4 py-2"
                :class="queueStatus?.is_session_active ? 'bg-success-100' : 'bg-stone-100'"
            >
                <span
                    class="text-xs font-bold"
                    :class="queueStatus?.is_session_active ? 'text-success-700' : 'text-muted'"
                >{{ queueStatus?.is_session_active ? 'Antrean dibuka' : 'Antrean belum dibuka' }}</span>
                <span class="text-[10px] font-bold text-muted">
                    {{ store.ordering_mode === 'queue_and_order' ? 'Antrean + pesanan' : 'Antrean saja' }}
                </span>
            </div>

            <section
                v-if="hasBlockingExistingQueue"
                class="flex flex-1 flex-col"
            >
                <div class="bg-info-600 px-4 py-5 text-center text-white">
                    <p class="text-xs font-bold uppercase tracking-[0.15em]">NOMOR ANTRIAN KAMU</p>
                    <p class="mt-2 text-5xl font-extrabold tracking-tight">{{ existingQueue.formatted_number }}</p>
                    <p v-if="existingQueue.customer_name" class="mt-1 text-xs font-bold">
                        Atas nama {{ existingQueue.customer_name }}
                    </p>
                </div>

                <div class="flex-1 px-4 py-4">
                    <p v-if="existingQueueTrackingLoading" class="text-sm text-muted" aria-live="polite">
                        Memeriksa status antrean...
                    </p>
                    <p v-else-if="existingQueueTrackingError" class="text-sm text-rose-700" role="alert">
                        {{ existingQueueTrackingError }}
                        <button type="button" class="ml-1 font-bold underline" @click="refreshQueueStatus">Coba lagi</button>
                    </p>
                    <p v-else-if="existingQueueTracking?.status" class="text-sm font-bold text-muted">
                        Status: {{ customerQueueStatusLabel }}
                    </p>

                    <p class="mt-3 text-sm leading-6 text-muted">
                        {{ existingOrder
                            ? 'Pesanan untuk antrean ini sudah dibuat.'
                            : 'Gunakan tombol di bawah untuk melanjutkan.' }}
                    </p>
                </div>

                <div class="mt-auto space-y-2 px-4 pb-5">
                    <RouterLink
                        v-if="existingOrder"
                        :to="{ name: 'order-success', params: { accessToken: existingQueue.access_token } }"
                        class="flex min-h-[52px] w-full items-center justify-center rounded-lg bg-success-600 text-sm font-extrabold uppercase text-white transition-colors active:bg-success-700"
                    >LIHAT PESANAN</RouterLink>
                    <RouterLink
                        v-else-if="existingQueue.ordering_mode === 'queue_and_order' && queueStatus?.is_session_active"
                        :to="{ name: 'menu', params: { token } }"
                        class="flex min-h-[52px] w-full items-center justify-center rounded-lg bg-info-600 text-sm font-extrabold uppercase text-white transition-colors active:bg-info-700"
                    >PESAN MENU</RouterLink>
                    <RouterLink
                        v-if="!existingOrder"
                        :to="{ name: 'order-success', params: { accessToken: existingQueue.access_token } }"
                        class="flex min-h-[44px] w-full items-center justify-center rounded-lg border-2 border-stone-300 text-sm font-bold text-ink transition-colors active:bg-stone-100"
                    >LIHAT STATUS ANTREAN</RouterLink>
                </div>
            </section>

            <section v-else class="flex flex-1 flex-col">
                <p v-if="previousQueueFinished" class="bg-success-50 px-4 py-3 text-sm font-bold text-success-700" role="status">
                    Antrean sebelumnya sudah selesai. Anda dapat mengambil antrean baru.
                </p>

                <div class="bg-info-600 px-4 py-5 text-center text-white">
                    <p class="text-xs font-bold uppercase tracking-[0.15em]">NOMOR ANTRIAN KAMU</p>
                    <p class="mt-2 text-5xl font-extrabold tracking-tight">{{ store.queue_prefix }}-{{ nextNumberDisplay }}</p>
                </div>

                <div class="flex flex-1 flex-col px-4 py-5">
                    <p v-if="queueStatus?.is_session_active && queueStatus?.waiting_count > 0" class="text-center text-sm font-bold leading-6 text-ink">
                        KAMU HARUS MENUNGGU {{ queueStatus.waiting_count }} ANTRIAN LAGI.
                        <br>MASIH MAU TETAP {{ store.ordering_mode === 'queue_and_order' ? 'PESAN' : 'AMBIL ANTRIAN' }}?
                    </p>

                    <p v-if="queueError" class="mt-3 bg-rose-50 px-4 py-3 text-sm leading-5 text-rose-800" role="alert">
                        {{ queueError }}
                        <button type="button" class="ml-1 font-bold underline underline-offset-2" @click="refreshQueueStatus">
                            Muat ulang
                        </button>
                    </p>

                    <div class="mt-5 flex-1">
                        <p class="text-sm font-bold leading-6 text-ink">
                            Silahkan isi nama &amp; no.wa agar petugas mudah memanggil anda
                        </p>

                        <label v-if="queueStatus?.is_session_active" class="mt-4 block">
                            <span class="text-xs font-extrabold uppercase tracking-wide text-muted">NAMA (OPSIONAL)</span>
                            <input
                                v-model="customerName"
                                type="text"
                                maxlength="100"
                                placeholder="Masukkan nama"
                                class="mt-2 block min-h-[48px] w-full rounded-lg border-2 border-stone-300 bg-white px-4 text-sm font-bold text-ink outline-none placeholder:font-normal placeholder:text-stone-400 focus:border-info-600"
                            >
                        </label>

                        <label v-if="queueStatus?.is_session_active" class="mt-4 block">
                            <span class="text-xs font-extrabold uppercase tracking-wide text-muted">NO.WA (BISA DIKOSONGKAN)</span>
                            <input
                                v-model="customerPhone"
                                type="tel"
                                inputmode="tel"
                                maxlength="30"
                                placeholder="08123456789"
                                class="mt-2 block min-h-[48px] w-full rounded-lg border-2 border-stone-300 bg-white px-4 text-sm font-bold text-ink outline-none placeholder:font-normal placeholder:text-stone-400 focus:border-info-600"
                            >
                        </label>

                        <p v-if="queueStatus?.is_session_active" class="mt-2 text-xs font-bold text-rose-600">*jika pesanan ditinggal cantumkan no.wa</p>
                    </div>

                    <p
                        v-if="queueSubmitError"
                        class="mt-3 bg-rose-50 px-4 py-3 text-sm leading-5 text-rose-800"
                        role="alert"
                    >{{ queueSubmitError }}</p>

                    <button
                        type="button"
                        class="mt-4 min-h-[52px] w-full rounded-lg bg-success-600 text-base font-extrabold uppercase text-white transition-colors active:bg-success-700 focus-visible:ring-2 focus-visible:ring-success-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:bg-stone-300 disabled:text-stone-600"
                        :disabled="!queueStatus?.is_session_active || queueSubmitting"
                        @click="createQueue"
                    >{{ queueSubmitting
                        ? 'MENGAMBIL ANTREAN...'
                        : (queueStatus?.is_session_active ? 'AMBIL ANTRIAN' : 'ANTREAN BELUM DIBUKA') }}</button>

                    <p class="mt-3 text-center text-xs leading-5 text-muted">
                        {{ store.ordering_mode === 'queue_and_order'
                            ? 'Pembayaran dilakukan langsung di toko.'
                            : 'Simpan nomor antrean Anda.' }}
                    </p>
                </div>
            </section>
        </template>
    </AppShell>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import api, { getErrorMessage, getQueueErrorMessage, isNotFound, isRequestCanceled } from '../api';
import AppShell from '../components/AppShell.vue';
import ErrorState from '../components/ErrorState.vue';
import LoadingState from '../components/LoadingState.vue';
import { getOrder, getQueueContext, saveQueueContext } from '../storage';
import { canTakeAnotherQueue } from '../queueState';

const route = useRoute();
const router = useRouter();
const token = computed(() => String(route.params.token ?? ''));

const loading = ref(true);
const notFound = ref(false);
const error = ref(null);
const queueError = ref(null);
const store = ref(null);
const queueStatus = ref(null);
const queueContext = ref(getQueueContext());
const existingQueueTracking = ref(null);
const existingQueueTrackingLoading = ref(false);
const existingQueueTrackingError = ref(null);
const customerName = ref('');
const customerPhone = ref('');
const queueSubmitting = ref(false);
const queueSubmitError = ref(null);
const queueKey = ref(null);

const existingQueue = computed(() => {
    const context = queueContext.value;

    return context && context.store_token === token.value && context.access_token
        ? context
        : null;
});

const existingOrder = computed(() => (
    existingQueue.value ? getOrder(existingQueue.value.access_token) : null
));
const hasBlockingExistingQueue = computed(() => Boolean(
    existingQueue.value && !canTakeAnotherQueue(existingQueueTracking.value?.status),
));
const previousQueueFinished = computed(() => (
    existingQueue.value && ['completed', 'cancelled'].includes(existingQueueTracking.value?.status)
));
const customerQueueStatusLabel = computed(() => ({
    waiting: 'MENUNGGU',
    called: 'NOMOR KAMU DIPANGGIL',
    in_service: 'SEDANG DILAYANI',
    skipped: 'ANTREAN DILEWATI',
    completed: 'ANTREAN SELESAI',
    cancelled: 'ANTREAN DIBATALKAN',
}[existingQueueTracking.value?.status] ?? 'Memeriksa'));

const estimatedWaitDisplay = computed(() => {
    if (!queueStatus.value?.is_session_active) return '—';
    const minutes = queueStatus.value.estimated_wait_minutes ?? 0;
    return `± ${minutes}`;
});

const nextNumberDisplay = computed(() => {
    const waiting = queueStatus.value?.waiting_count ?? 0;
    const serving = queueStatus.value?.currently_serving ?? '—';
    if (serving === '—') return '?';
    const parts = serving.split('-');
    if (parts.length < 2) return '?';
    const num = parseInt(parts[1]);
    if (isNaN(num)) return '?';
    return num + waiting + 1;
});

let pollTimer = null;
let storeRequestController = null;
let queueRequestController = null;
let requestInFlight = false;
let componentMounted = false;
let generationId = 0;

function isCurrentRequest(storeToken, requestGeneration) {
    return componentMounted
        && requestGeneration === generationId
        && storeToken === token.value;
}

function abortStoreRequest() {
    storeRequestController?.abort();
    storeRequestController = null;
    requestInFlight = false;
}

function abortQueueRequest() {
    queueRequestController?.abort();
    queueRequestController = null;
    queueSubmitting.value = false;
}

function resetForToken(storeToken) {
    generationId += 1;
    abortStoreRequest();
    abortQueueRequest();
    stopPolling();

    store.value = null;
    queueStatus.value = null;
    existingQueueTracking.value = null;
    existingQueueTrackingError.value = null;
    existingQueueTrackingLoading.value = false;
    loading.value = Boolean(storeToken);
    notFound.value = false;
    error.value = null;
    queueError.value = null;
    customerName.value = '';
    customerPhone.value = '';
    queueSubmitError.value = null;
    queueKey.value = null;
    queueContext.value = getQueueContext();

    if (storeToken) {
        load(storeToken, generationId);
    } else {
        loading.value = false;
    }
}

async function load(storeToken = token.value, requestGeneration = generationId) {
    if (!isCurrentRequest(storeToken, requestGeneration) || requestInFlight) {
        return;
    }

    loading.value = true;
    error.value = null;
    notFound.value = false;
    queueError.value = null;
    requestInFlight = true;
    const controller = new AbortController();
    storeRequestController = controller;

    try {
        const response = await api.get(
            `/public/stores/${encodeURIComponent(storeToken)}`,
            { signal: controller.signal },
        );

        if (!isCurrentRequest(storeToken, requestGeneration)) {
            return;
        }

        store.value = response.data.data;
        document.title = `${store.value.name} - TAPZY`;

        await fetchQueueStatus(storeToken, requestGeneration, controller);
        await fetchExistingQueueTracking(storeToken, requestGeneration, controller);

        if (isCurrentRequest(storeToken, requestGeneration)) {
            loading.value = false;
            startPolling();
        }
    } catch (requestError) {
        if (!isCurrentRequest(storeToken, requestGeneration) || isRequestCanceled(requestError)) {
            return;
        }

        if (isNotFound(requestError)) {
            notFound.value = true;
        } else {
            error.value = getErrorMessage(requestError);
        }

        loading.value = false;
    } finally {
        if (storeRequestController === controller) {
            storeRequestController = null;
            requestInFlight = false;
        }
    }
}

async function fetchQueueStatus(storeToken, requestGeneration, controller) {
    queueError.value = null;

    try {
        const response = await api.get(
            `/public/stores/${encodeURIComponent(storeToken)}/queue-status`,
            { signal: controller.signal },
        );
        if (isCurrentRequest(storeToken, requestGeneration)) {
            queueStatus.value = response.data.data;
        }
    } catch (requestError) {
        if (isCurrentRequest(storeToken, requestGeneration) && !isRequestCanceled(requestError)) {
            queueError.value = getErrorMessage(requestError);
        }
    }
}

async function fetchExistingQueueTracking(storeToken, requestGeneration, controller) {
    const context = existingQueue.value;
    if (!context || context.store_token !== storeToken || canTakeAnotherQueue(existingQueueTracking.value?.status)) {
        existingQueueTrackingLoading.value = false;
        return;
    }

    existingQueueTrackingLoading.value = true;
    existingQueueTrackingError.value = null;

    try {
        const response = await api.get(
            `/public/queues/${encodeURIComponent(context.access_token)}`,
            { signal: controller.signal },
        );
        if (isCurrentRequest(storeToken, requestGeneration)
            && existingQueue.value?.access_token === context.access_token) {
            existingQueueTracking.value = response.data?.data ?? null;
        }
    } catch (requestError) {
        if (!isCurrentRequest(storeToken, requestGeneration) || isRequestCanceled(requestError)) return;
        if (isNotFound(requestError)) {
            existingQueueTracking.value = { status: 'not_found' };
        } else {
            existingQueueTrackingError.value = getErrorMessage(requestError);
        }
    } finally {
        if (isCurrentRequest(storeToken, requestGeneration)) existingQueueTrackingLoading.value = false;
    }
}

async function refreshQueueStatus() {
    if (!store.value || requestInFlight || !componentMounted) {
        return;
    }

    const storeToken = token.value;
    const requestGeneration = generationId;
    const controller = new AbortController();
    requestInFlight = true;
    storeRequestController = controller;

    try {
        await fetchQueueStatus(storeToken, requestGeneration, controller);
        await fetchExistingQueueTracking(storeToken, requestGeneration, controller);
    } finally {
        if (storeRequestController === controller) {
            storeRequestController = null;
            requestInFlight = false;
        }
    }
}

async function createQueue() {
    if (queueSubmitting.value || !queueStatus.value?.is_session_active) {
        return;
    }

    queueSubmitting.value = true;
    queueSubmitError.value = null;
    const storeToken = token.value;
    const requestGeneration = generationId;
    const controller = new AbortController();
    queueRequestController = controller;

    try {
        if (!queueKey.value) {
            queueKey.value = generateIdempotencyKey();
        }

        if (!queueKey.value) {
            queueSubmitError.value = 'Perangkat tidak dapat membuat kunci permintaan yang aman. Silakan gunakan peramban terbaru.';
            return;
        }

        const payload = {
            source: 'nfc',
        };
        const name = customerName.value.trim();

        if (name !== '') {
            payload.customer_name = name;
        }
        const phone = customerPhone.value.trim();

        if (phone !== '') {
            payload.customer_phone = phone;
        }

        const response = await api.post(
            `/public/stores/${encodeURIComponent(storeToken)}/queues`,
            payload,
            {
                headers: {
                    'Idempotency-Key': queueKey.value,
                },
                signal: controller.signal,
            },
        );

        if (!isCurrentRequest(storeToken, requestGeneration)) {
            return;
        }

        const data = response.data?.data;

        if (!data?.access_token) {
            queueSubmitError.value = 'Antrean sudah diproses, tetapi tautan tidak dapat dipulihkan. Silakan hubungi petugas.';

            return;
        }

        const context = {
            access_token: data.access_token,
            store_token: storeToken,
            store_name: store.value?.name ?? 'Toko',
            ordering_mode: store.value?.ordering_mode ?? 'queue_and_order',
            queue_number: data.queue_number,
            formatted_number: data.formatted_number,
            customer_name: data.customer_name ?? null,
            customer_phone: data.customer_phone ?? null,
            created_at: data.created_at ?? new Date().toISOString(),
        };

        saveQueueContext(context);
        queueContext.value = context;
        queueKey.value = null;

        if (store.value?.ordering_mode === 'queue_and_order') {
            await router.push({
                name: 'menu',
                params: { token: storeToken },
            });
        } else {
            await router.push({
                name: 'order-success',
                params: { accessToken: context.access_token },
            });
        }
    } catch (requestError) {
        if (isCurrentRequest(storeToken, requestGeneration) && !isRequestCanceled(requestError)) {
            queueSubmitError.value = getQueueErrorMessage(requestError);
        }
    } finally {
        if (queueRequestController === controller) {
            queueRequestController = null;
            queueSubmitting.value = false;
        }
    }
}

function generateIdempotencyKey() {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    if (typeof crypto !== 'undefined' && typeof crypto.getRandomValues === 'function') {
        const bytes = new Uint8Array(16);
        crypto.getRandomValues(bytes);
        bytes[6] = (bytes[6] & 0x0f) | 0x40;
        bytes[8] = (bytes[8] & 0x3f) | 0x80;

        return [...bytes].map((byte, index) => {
            const hex = byte.toString(16).padStart(2, '0');

            return [4, 6, 8, 10].includes(index) ? `-${hex}` : hex;
        }).join('');
    }

    return null;
}

watch([customerName, customerPhone], () => {
    queueKey.value = null;
});

function startPolling() {
    if (pollTimer !== null || !componentMounted) {
        return;
    }

    pollTimer = window.setInterval(() => {
        if (document.visibilityState === 'visible') {
            refreshQueueStatus();
        }
    }, 10000);
}

function stopPolling() {
    if (pollTimer !== null) {
        window.clearInterval(pollTimer);
        pollTimer = null;
    }
}

function handleVisibilityChange() {
    if (document.visibilityState === 'visible' && store.value && !notFound.value) {
        refreshQueueStatus();
    }
}

onMounted(() => {
    componentMounted = true;
    document.addEventListener('visibilitychange', handleVisibilityChange);
    resetForToken(token.value);
});

watch(
    () => String(route.params.token ?? ''),
    (storeToken, previousToken) => {
        if (!componentMounted || storeToken === previousToken) {
            return;
        }

        resetForToken(storeToken);
    },
);

onBeforeUnmount(() => {
    componentMounted = false;
    generationId += 1;
    stopPolling();
    document.removeEventListener('visibilitychange', handleVisibilityChange);
    abortStoreRequest();
    abortQueueRequest();
});
</script>
