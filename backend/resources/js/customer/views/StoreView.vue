<template>
    <AppShell>
        <LoadingState v-if="loading" />

        <ErrorState
            v-else-if="error"
            :message="error"
            @retry="load"
        />

        <section
            v-else-if="notFound"
            class="rounded-3xl border border-line bg-white p-6 text-center shadow-card"
        >
            <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-brand-50 text-brand-600">
                <svg viewBox="0 0 24 24" fill="none" class="h-8 w-8" aria-hidden="true">
                    <path
                        d="M12 9v4m0 4h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    />
                </svg>
            </div>
            <h1 class="mt-4 text-lg font-extrabold text-ink">Toko tidak ditemukan</h1>
            <p class="mt-2 text-sm leading-6 text-muted">
                Tautan NFC atau QR ini tidak valid, kartu tidak aktif, atau toko sedang tidak dapat diakses.
            </p>
        </section>

        <template v-else>
            <section class="overflow-hidden rounded-3xl border border-line bg-white shadow-card">
                <div class="bg-gradient-to-br from-brand-600 to-brand-700 px-5 py-6 text-white">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-xs font-bold uppercase tracking-[0.22em] text-white/75">TAPZY</p>
                            <h1 class="mt-2 text-2xl font-extrabold leading-tight">{{ store.name }}</h1>
                            <p class="mt-1 text-sm text-white/80">Nomor antrean diawali {{ store.queue_prefix }}</p>
                        </div>
                        <span class="shrink-0 rounded-full bg-white/15 px-3 py-1 text-xs font-bold text-white backdrop-blur">
                            {{ store.ordering_mode === 'queue_and_order' ? 'Antrean + pesanan' : 'Antrean saja' }}
                        </span>
                    </div>
                    <p v-if="store.description" class="mt-4 text-sm leading-6 text-white/85">
                        {{ store.description }}
                    </p>
                </div>

                <dl class="grid gap-0 divide-y divide-line px-5 py-4 text-sm sm:grid-cols-2 sm:divide-y-0 sm:divide-x">
                    <div v-if="store.address" class="py-3 sm:pr-4">
                        <dt class="text-xs font-bold uppercase tracking-wide text-muted">Alamat</dt>
                        <dd class="mt-1 leading-5 text-ink">{{ store.address }}</dd>
                    </div>
                    <div v-if="store.phone" class="py-3 sm:pl-4">
                        <dt class="text-xs font-bold uppercase tracking-wide text-muted">Telepon</dt>
                        <dd class="mt-1">
                            <a :href="`tel:${store.phone}`" class="font-bold text-brand-600 underline-offset-2 hover:underline">
                                {{ store.phone }}
                            </a>
                        </dd>
                    </div>
                    <div v-if="safeMapsUrl" class="py-3 sm:col-span-2">
                        <dt class="text-xs font-bold uppercase tracking-wide text-muted">Lokasi</dt>
                        <dd class="mt-1">
                            <a
                                :href="safeMapsUrl"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex min-h-9 items-center gap-2 rounded-xl border border-line bg-canvas px-3 text-sm font-bold text-info-600 transition hover:border-info-200"
                            >
                                Buka peta
                            </a>
                        </dd>
                    </div>
                </dl>
            </section>

            <section class="mt-4 rounded-3xl border border-line bg-white p-5 shadow-card" aria-live="polite">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-base font-extrabold text-ink">Status antrean</h2>
                    <span
                        class="rounded-full px-3 py-1 text-xs font-bold"
                        :class="queueStatus?.is_session_active
                            ? 'bg-success-100 text-success-700'
                            : 'bg-stone-100 text-muted'"
                    >
                        {{ queueStatus?.is_session_active ? 'Antrean dibuka' : 'Antrean belum dibuka' }}
                    </span>
                </div>

                <div class="mt-4 grid grid-cols-2 gap-3">
                    <div class="rounded-2xl bg-info-50 p-4">
                        <p class="text-xs font-bold uppercase tracking-wide text-info-700">Sedang dilayani</p>
                        <p class="mt-2 text-3xl font-extrabold text-info-700">{{ queueStatus?.currently_serving ?? '—' }}</p>
                    </div>
                    <div class="rounded-2xl bg-info-50 p-4">
                        <p class="text-xs font-bold uppercase tracking-wide text-info-700">Masih menunggu</p>
                        <p class="mt-2 text-3xl font-extrabold text-info-700">{{ queueStatus?.waiting_count ?? 0 }}</p>
                    </div>
                    <div class="rounded-2xl bg-canvas p-4">
                        <p class="text-xs font-bold uppercase tracking-wide text-muted">Estimasi tunggu</p>
                        <p class="mt-2 text-2xl font-extrabold text-ink">{{ estimatedWaitLabel }}</p>
                    </div>
                    <div class="rounded-2xl bg-canvas p-4">
                        <p class="text-xs font-bold uppercase tracking-wide text-muted">Rata-rata layanan</p>
                        <p class="mt-2 text-2xl font-extrabold text-ink">{{ queueStatus?.avg_service_time_minutes ?? store.avg_service_time }} menit</p>
                    </div>
                </div>

                <p v-if="queueError" class="mt-4 rounded-2xl bg-rose-50 px-4 py-3 text-sm leading-5 text-rose-800" role="alert">
                    {{ queueError }}
                    <button type="button" class="ml-1 font-bold underline underline-offset-2" @click="refreshQueueStatus">
                        Muat ulang
                    </button>
                </p>
            </section>

            <section
                v-if="hasBlockingExistingQueue"
                class="mt-4 rounded-3xl border border-info-200 bg-white p-5 shadow-card"
            >
                <h2 class="text-base font-extrabold text-ink">Antrean Anda</h2>
                <div class="mt-3 rounded-2xl bg-info-50 px-4 py-5 text-center">
                    <p class="text-xs font-bold uppercase tracking-wide text-info-700">Nomor antrean</p>
                    <p class="mt-1 text-4xl font-extrabold tracking-tight text-info-700">{{ existingQueue.formatted_number }}</p>
                    <p class="mt-1 text-xs font-medium text-info-700">
                        {{ existingQueue.customer_name ? `Atas nama ${existingQueue.customer_name}` : 'Simpan halaman ini' }}
                    </p>
                </div>

                <p v-if="existingQueueTrackingLoading" class="mt-3 text-sm text-muted" aria-live="polite">
                    Memeriksa status antrean Anda...
                </p>
                <p v-else-if="existingQueueTrackingError" class="mt-3 text-sm text-rose-700" role="alert">
                    {{ existingQueueTrackingError }}
                    <button type="button" class="ml-1 font-bold underline" @click="refreshQueueStatus">Coba lagi</button>
                </p>
                <p v-else-if="existingQueueTracking?.status" class="mt-3 text-sm font-medium text-muted">
                    Status antrean: {{ customerQueueStatusLabel }}
                </p>

                <p class="mt-3 text-sm leading-6 text-muted">
                    {{ existingOrder
                        ? 'Pesanan untuk antrean ini sudah dibuat.'
                        : 'Gunakan tombol di bawah untuk melanjutkan.' }}
                </p>

                <div class="mt-4 space-y-2">
                    <RouterLink
                        v-if="existingOrder"
                        :to="{ name: 'order-success', params: { accessToken: existingQueue.access_token } }"
                        class="inline-flex min-h-12 w-full items-center justify-center rounded-2xl bg-brand-600 px-4 text-sm font-bold text-white transition hover:bg-brand-700"
                    >
                        Lihat Pesanan
                    </RouterLink>
                    <RouterLink
                        v-else-if="existingQueue.ordering_mode === 'queue_and_order' && queueStatus?.is_session_active"
                        :to="{ name: 'menu', params: { token } }"
                        class="inline-flex min-h-12 w-full items-center justify-center rounded-2xl bg-brand-600 px-4 text-sm font-bold text-white transition hover:bg-brand-700"
                    >
                        Pesan Menu
                    </RouterLink>
                    <RouterLink
                        v-if="!existingOrder"
                        :to="{ name: 'order-success', params: { accessToken: existingQueue.access_token } }"
                        class="inline-flex min-h-11 w-full items-center justify-center rounded-2xl border border-line bg-white px-4 text-sm font-bold text-ink transition hover:bg-canvas"
                    >
                        Lihat Status Antrean
                    </RouterLink>
                </div>
            </section>

            <section v-else class="mt-4 rounded-3xl border border-line bg-white p-5 shadow-card">
                <p v-if="previousQueueFinished" class="mb-4 rounded-2xl bg-success-50 px-4 py-3 text-sm font-medium text-success-700" role="status">
                    Antrean sebelumnya sudah selesai. Anda dapat mengambil antrean baru; riwayat lama tetap tersimpan.
                </p>

                <div class="flex items-start gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-brand-50 text-brand-600">
                        <svg viewBox="0 0 24 24" fill="none" class="h-5 w-5" aria-hidden="true"><path d="M4 12h16M4 6h16M4 18h10" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" /></svg>
                    </span>
                    <div>
                        <h2 class="text-base font-extrabold text-ink">
                            {{ store.ordering_mode === 'queue_and_order' ? 'Antrean dan pesanan' : 'Antrean saja' }}
                        </h2>
                        <p class="mt-1 text-sm leading-6 text-muted">
                            {{ store.ordering_mode === 'queue_and_order'
                                ? 'Ambil nomor antrean, lalu pilih menu jika ingin memesan. Pembayaran dilakukan langsung di toko.'
                                : 'Toko ini hanya menggunakan antrean. Pemesanan menu tidak tersedia.' }}
                        </p>
                    </div>
                </div>

                <label v-if="queueStatus?.is_session_active" class="mt-5 block">
                    <span class="text-xs font-bold uppercase tracking-wide text-muted">Nama (opsional)</span>
                    <input
                        v-model="customerName"
                        type="text"
                        maxlength="100"
                        placeholder="Nama untuk dipanggil"
                        class="mt-2 min-h-11 w-full rounded-2xl border border-line bg-canvas px-4 text-sm text-ink outline-none placeholder:text-muted focus:border-brand-500 focus:ring-2 focus:ring-brand-100"
                    />
                </label>

                <label v-if="queueStatus?.is_session_active" class="mt-3 block">
                    <span class="text-xs font-bold uppercase tracking-wide text-muted">Nomor WhatsApp (opsional)</span>
                    <input
                        v-model="customerPhone"
                        type="tel"
                        inputmode="tel"
                        maxlength="30"
                        placeholder="08123456789"
                        class="mt-2 min-h-11 w-full rounded-2xl border border-line bg-canvas px-4 text-sm text-ink outline-none placeholder:text-muted focus:border-brand-500 focus:ring-2 focus:ring-brand-100"
                    />
                </label>

                <button
                    type="button"
                    class="mt-4 inline-flex min-h-12 w-full items-center justify-center rounded-2xl bg-brand-600 px-4 text-sm font-bold text-white shadow-sm transition hover:bg-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:bg-stone-300 disabled:text-stone-600"
                    :disabled="!queueStatus?.is_session_active || queueSubmitting"
                    @click="createQueue"
                >
                    {{ queueSubmitting
                        ? 'Mengambil antrean...'
                        : (queueStatus?.is_session_active ? 'Ambil Antrean' : 'Antrean belum dibuka') }}
                </button>

                <p
                    v-if="queueSubmitError"
                    class="mt-3 rounded-2xl bg-rose-50 px-4 py-3 text-sm leading-5 text-rose-800"
                    role="alert"
                >
                    {{ queueSubmitError }}
                </p>

                <p class="mt-3 text-center text-xs leading-5 text-muted">
                    {{ store.ordering_mode === 'queue_and_order'
                        ? 'Pembayaran dilakukan langsung di toko.'
                        : 'Simpan nomor antrean Anda.' }}
                </p>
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

let pollTimer = null;
let storeRequestController = null;
let queueRequestController = null;
let requestInFlight = false;
let componentMounted = false;
let generationId = 0;

const safeMapsUrl = computed(() => {
    const url = store.value?.google_maps_url;

    if (typeof url !== 'string') {
        return null;
    }

    return /^https?:\/\//i.test(url) ? url : null;
});

const estimatedWaitLabel = computed(() => {
    if (!queueStatus.value?.is_session_active) {
        return '—';
    }

    return `${queueStatus.value.estimated_wait_minutes ?? 0} menit`;
});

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

        await router.push({
            name: 'order-success',
            params: { accessToken: context.access_token },
        });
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
