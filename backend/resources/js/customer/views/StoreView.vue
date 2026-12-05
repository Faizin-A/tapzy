<template>
    <AppShell :store-name="store?.name ?? ''" hide-header>
        <LoadingState v-if="loading" />

        <ErrorState
            v-else-if="error"
            :message="error"
            @retry="load"
        />

        <section v-else-if="notFound" class="mx-4 my-6 rounded-3xl border border-line bg-white px-5 py-10 text-center shadow-card">
            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-50 text-xl font-black text-brand-700">TZ</div>
            <p class="mt-5 text-lg font-extrabold text-ink">Toko tidak ditemukan</p>
            <p class="mt-2 text-sm leading-6 text-muted">
                Tautan NFC atau QR ini tidak valid, kartu tidak aktif, atau toko sedang tidak dapat diakses.
            </p>
        </section>

        <template v-else>
            <header class="relative overflow-hidden bg-ink px-5 pb-6 pt-5 text-white sm:px-7">
                <div class="absolute -right-14 -top-20 h-48 w-48 rounded-full border-[28px] border-brand-500/20" />
                <div class="relative flex items-start justify-between gap-4">
                    <div class="flex min-w-0 items-center gap-3">
                        <div class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-brand-500 text-lg font-black tracking-tight shadow-sm">{{ storeInitials }}</div>
                        <div class="min-w-0">
                            <p class="text-[10px] font-bold uppercase tracking-[0.2em] text-brand-200">TAPZY STORE</p>
                            <h1 class="mt-1 truncate text-2xl font-black tracking-tight">{{ store.name }}</h1>
                        </div>
                    </div>
                    <span class="shrink-0 rounded-full px-3 py-1.5 text-xs font-bold tracking-wide" :class="isStoreOpen ? 'bg-success-400/20 text-success-200' : 'bg-white/10 text-stone-300'">
                        <span class="mr-1.5 inline-block h-1.5 w-1.5 rounded-full align-middle" :class="isStoreOpen ? 'bg-success-300' : 'bg-stone-400'" />{{ isStoreOpen ? 'BUKA' : 'TUTUP' }}
                    </span>
                </div>
                <div class="relative mt-5 flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-stone-300">
                    <span v-if="store.address" class="flex items-center gap-2"><span class="text-brand-300">●</span>{{ store.address }}</span>
                    <a v-if="store.google_maps_url" :href="store.google_maps_url" target="_blank" rel="noopener noreferrer" class="font-bold text-white underline decoration-brand-400 underline-offset-4">Buka Google Maps</a>
                </div>
            </header>

            <section v-if="store.merchant_activation_available" class="mx-4 my-5 rounded-3xl border border-brand-200 bg-white p-5 shadow-card sm:mx-6 sm:p-6">
                <div class="flex items-start gap-3">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-sm font-black text-brand-700">01</div>
                    <div>
                        <p class="text-xs font-extrabold uppercase tracking-[0.16em] text-brand-700">Aktivasi merchant</p>
                        <h2 class="mt-1 text-xl font-extrabold tracking-tight text-ink">Siapkan toko Anda</h2>
                        <p class="mt-2 text-sm leading-6 text-muted">Lengkapi profil dan buat kredensial untuk mulai mengelola antrean dari dashboard merchant.</p>
                        <p class="mt-3 font-mono text-xs font-bold text-muted">{{ store.store_code }}</p>
                    </div>
                </div>

                <button
                    v-if="!activationOpen"
                    type="button"
                    class="mt-5 min-h-[52px] w-full rounded-xl bg-brand-600 px-4 text-sm font-extrabold uppercase tracking-wide text-white transition-colors hover:bg-brand-700 active:bg-brand-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2"
                    @click="activationOpen = true"
                >Aktivasi sebagai Merchant</button>

                <form v-else class="mt-5 space-y-4" @submit.prevent="activateMerchant">
                    <label class="block text-sm font-bold text-ink">Nama merchant
                        <input v-model.trim="activationForm.name" required maxlength="150" autocomplete="name" placeholder="Nama Anda" class="mt-2 block min-h-[50px] w-full rounded-xl border border-line bg-canvas px-4 text-sm outline-none transition-colors placeholder:text-stone-400 focus:border-brand-600 focus:bg-white focus:ring-2 focus:ring-brand-100">
                    </label>
                    <label class="block text-sm font-bold text-ink">Username baru
                        <input v-model.trim="activationForm.username" required minlength="3" maxlength="50" pattern="[A-Za-z0-9_-]+" autocomplete="username" placeholder="username toko" class="mt-2 block min-h-[50px] w-full rounded-xl border border-line bg-canvas px-4 text-sm outline-none transition-colors placeholder:text-stone-400 focus:border-brand-600 focus:bg-white focus:ring-2 focus:ring-brand-100">
                    </label>
                    <label class="block text-sm font-bold text-ink">Kode aktivasi dari Admin
                        <input v-model.trim="activationForm.activation_code" required minlength="29" maxlength="29" pattern="[A-HJ-NP-Z2-9]{4}(-[A-HJ-NP-Z2-9]{4}){5}" autocomplete="one-time-code" autocapitalize="characters" spellcheck="false" placeholder="ABCD-EFGH-JKLM-NPQR-STUV-WXYZ" class="mt-2 block min-h-[50px] w-full rounded-xl border border-line bg-canvas px-4 font-mono text-sm font-bold uppercase tracking-wider outline-none transition-colors placeholder:font-normal placeholder:tracking-normal placeholder:text-stone-400 focus:border-brand-600 focus:bg-white focus:ring-2 focus:ring-brand-100">
                        <span class="mt-1.5 block text-xs font-normal leading-5 text-muted">Minta kode ini langsung dari pemilik atau Admin. Kode tidak terdapat pada QR/NFC.</span>
                    </label>
                    <label class="block text-sm font-bold text-ink">Nama toko
                        <input v-model.trim="activationForm.store_name" required maxlength="150" autocomplete="organization" class="mt-2 block min-h-[50px] w-full rounded-xl border border-line bg-canvas px-4 text-sm outline-none transition-colors placeholder:text-stone-400 focus:border-brand-600 focus:bg-white focus:ring-2 focus:ring-brand-100">
                    </label>
                    <label class="block text-sm font-bold text-ink">Nomor telepon toko (opsional)
                        <input v-model.trim="activationForm.store_phone" maxlength="30" autocomplete="tel" placeholder="08xxxxxxxxxx" class="mt-2 block min-h-[50px] w-full rounded-xl border border-line bg-canvas px-4 text-sm outline-none transition-colors placeholder:text-stone-400 focus:border-brand-600 focus:bg-white focus:ring-2 focus:ring-brand-100">
                    </label>
                    <label class="block text-sm font-bold text-ink">Alamat toko (opsional)
                        <textarea v-model.trim="activationForm.store_address" maxlength="1000" rows="3" autocomplete="street-address" placeholder="Alamat toko" class="mt-2 block w-full rounded-xl border border-line bg-canvas px-4 py-3 text-sm outline-none transition-colors placeholder:text-stone-400 focus:border-brand-600 focus:bg-white focus:ring-2 focus:ring-brand-100" />
                    </label>
                    <label class="block text-sm font-bold text-ink">Password baru
                        <input v-model="activationForm.password" required minlength="12" type="password" autocomplete="new-password" placeholder="Minimal 12 karakter" class="mt-2 block min-h-[50px] w-full rounded-xl border border-line bg-canvas px-4 text-sm outline-none transition-colors placeholder:text-stone-400 focus:border-brand-600 focus:bg-white focus:ring-2 focus:ring-brand-100">
                    </label>
                    <label class="block text-sm font-bold text-ink">Konfirmasi password
                        <input v-model="activationForm.password_confirmation" required minlength="12" type="password" autocomplete="new-password" placeholder="Ulangi password" class="mt-2 block min-h-[50px] w-full rounded-xl border border-line bg-canvas px-4 text-sm outline-none transition-colors placeholder:text-stone-400 focus:border-brand-600 focus:bg-white focus:ring-2 focus:ring-brand-100">
                    </label>
                    <p v-if="activationError" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm leading-5 text-rose-800" role="alert">{{ activationError }}</p>
                    <div class="flex gap-2">
                        <button type="submit" class="min-h-[52px] flex-1 rounded-xl bg-brand-600 px-4 text-sm font-extrabold uppercase tracking-wide text-white shadow-sm transition-colors hover:bg-brand-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2 disabled:bg-stone-300" :disabled="activationSubmitting">
                            {{ activationSubmitting ? 'MENGAKTIFKAN...' : 'AKTIVASI AKUN' }}
                        </button>
                        <button type="button" class="min-h-[52px] rounded-xl border border-line px-4 text-sm font-bold text-ink" :disabled="activationSubmitting" @click="activationOpen = false">Batal</button>
                    </div>
                </form>
            </section>

            <template v-else>
            <section class="mx-4 mt-5 rounded-3xl border border-line bg-white p-4 shadow-card sm:mx-6 sm:p-5">
                <div class="mb-4 flex items-center justify-between">
                    <div><p class="text-xs font-extrabold uppercase tracking-[0.16em] text-brand-700">Status antrean</p><h2 class="mt-1 text-lg font-extrabold text-ink">Pantau sebelum datang</h2></div>
                    <span class="rounded-full px-3 py-1 text-[11px] font-bold" :class="queueStatus?.is_session_active ? 'bg-success-50 text-success-700' : 'bg-stone-100 text-muted'">{{ queueStatus?.is_session_active ? 'Sedang berjalan' : 'Belum dibuka' }}</span>
                </div>
                <div class="grid grid-cols-3 gap-2">
                <div class="px-3 py-4 text-center">
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-muted">Dilayani</p>
                    <p class="mt-1 text-xl font-bold tabular-nums text-ink">{{ queueStatus?.currently_serving ?? 'Belum ada' }}</p>
                </div>
                <div class="border-x border-line px-3 py-4 text-center">
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-muted">Menunggu</p>
                    <p class="mt-1 text-2xl font-black text-ink">{{ queueStatus?.waiting_count ?? '—' }}</p>
                </div>
                <div class="px-3 py-4 text-center">
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-muted">Estimasi</p>
                    <p class="mt-1 text-2xl font-black text-ink">{{ estimatedWaitDisplay }}</p>
                </div>
            </div>
                <p class="mt-3 border-t border-line pt-3 text-xs text-muted">{{ store.ordering_mode === 'queue_and_order' ? 'Tersedia antrean dan pemesanan menu.' : 'Tersedia antrean saja.' }}</p>
            </section>

            <section
                v-if="hasBlockingExistingQueue"
                class="flex flex-1 flex-col"
            >
                <div class="mx-4 mt-5 rounded-3xl bg-info-600 px-5 py-7 text-center text-white shadow-card sm:mx-6">
                    <p class="text-xs font-bold uppercase tracking-[0.15em] text-info-100">TIKET ANTREAN KAMU</p>
                    <p class="mt-2 text-6xl font-black tracking-tight">{{ existingQueue.formatted_number }}</p>
                    <p v-if="existingQueue.customer_name" class="mt-2 text-sm font-bold">
                        Atas nama {{ existingQueue.customer_name }}
                    </p>
                </div>

                <div class="flex-1 px-4 py-5 sm:px-6">
                    <p v-if="existingQueueTrackingLoading" class="text-sm text-muted" aria-live="polite">
                        Memeriksa status antrean...
                    </p>
                    <p v-else-if="existingQueueTrackingError" class="text-sm text-rose-700" role="alert">
                        {{ existingQueueTrackingError }}
                        <button type="button" class="ml-1 font-bold underline" @click="refreshQueueStatus">Coba lagi</button>
                    </p>
                    <p v-else-if="existingQueueTracking?.status" class="rounded-2xl bg-canvas px-4 py-3 text-sm font-bold text-ink">
                        Status antrean: <span class="text-brand-700">{{ customerQueueStatusLabel }}</span>
                    </p>

                    <p class="mt-3 text-sm leading-6 text-muted">
                        {{ existingOrder
                            ? 'Pesanan untuk antrean ini sudah dibuat.'
                            : 'Gunakan tombol di bawah untuk melanjutkan.' }}
                    </p>
                </div>

                <div class="mt-auto space-y-2 px-4 pb-6 sm:px-6">
                    <RouterLink
                        v-if="existingOrder"
                        :to="{ name: 'order-success', params: { accessToken: existingQueue.access_token } }"
                        class="flex min-h-[52px] w-full items-center justify-center rounded-xl bg-success-600 text-sm font-extrabold uppercase text-white shadow-sm transition-colors active:bg-success-700"
                    >LIHAT PESANAN</RouterLink>
                    <RouterLink
                        v-else-if="existingQueue.ordering_mode === 'queue_and_order' && queueStatus?.is_session_active"
                        :to="{ name: 'menu', params: { token } }"
                        class="flex min-h-[52px] w-full items-center justify-center rounded-xl bg-info-600 text-sm font-extrabold uppercase text-white shadow-sm transition-colors active:bg-info-700"
                    >PESAN MENU</RouterLink>
                    <RouterLink
                        v-if="!existingOrder"
                        :to="{ name: 'order-success', params: { accessToken: existingQueue.access_token } }"
                        class="flex min-h-[48px] w-full items-center justify-center rounded-xl border border-line text-sm font-bold text-ink transition-colors active:bg-stone-100"
                    >LIHAT STATUS ANTREAN</RouterLink>
                </div>
            </section>

            <section v-else class="flex flex-1 flex-col">
                <p v-if="previousQueueFinished" class="bg-success-50 px-4 py-3 text-sm font-bold text-success-700" role="status">
                    Antrean sebelumnya sudah selesai. Anda dapat mengambil antrean baru.
                </p>

                <div class="flex flex-1 flex-col px-4 py-5 sm:px-6">
                    <div
                        v-if="queueStatus?.is_session_active && queueStatus?.waiting_count > 0"
                        class="flex items-start gap-3 rounded-2xl border-2 border-rose-300 bg-rose-50 px-4 py-3.5 text-rose-900 shadow-sm"
                        role="status"
                        aria-live="polite"
                    >
                        <svg viewBox="0 0 24 24" fill="none" class="mt-0.5 h-5 w-5 shrink-0 text-rose-600" aria-hidden="true">
                            <path d="M12 9v4m0 4h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                        <p class="text-sm font-extrabold leading-6 text-rose-800">
                            KAMU HARUS MENUNGGU <span class="rounded bg-rose-600 px-1.5 py-0.5 text-white">{{ queueStatus.waiting_count }}</span> ANTRIAN LAGI.
                            <br>MASIH MAU TETAP {{ store.ordering_mode === 'queue_and_order' ? 'PESAN' : 'AMBIL ANTRIAN' }}?
                        </p>
                    </div>

                    <p v-if="queueError" class="mt-3 bg-rose-50 px-4 py-3 text-sm leading-5 text-rose-800" role="alert">
                        {{ queueError }}
                        <button type="button" class="ml-1 font-bold underline underline-offset-2" @click="refreshQueueStatus">
                            Muat ulang
                        </button>
                    </p>

                    <div class="mt-5 flex-1">
                        <p class="text-sm font-bold leading-6 text-ink">
                            Isi data berikut agar petugas mudah memanggil Anda.
                        </p>

                        <label v-if="queueStatus?.is_session_active" class="mt-4 block">
                            <span class="text-xs font-extrabold uppercase tracking-wide text-muted">NAMA (OPSIONAL)</span>
                            <input
                                v-model="customerName"
                                type="text"
                                maxlength="100"
                                placeholder="Masukkan nama"
                                :aria-invalid="Boolean(queueFieldErrors.customer_name)"
                                class="mt-2 block min-h-[52px] w-full rounded-xl border border-line bg-white px-4 text-sm font-medium text-ink outline-none transition-colors placeholder:font-normal placeholder:text-stone-400 focus:border-info-600 focus:ring-2 focus:ring-info-100"
                            >
                            <span v-if="queueFieldErrors.customer_name" class="mt-1 block text-xs font-semibold text-rose-700">{{ queueFieldErrors.customer_name }}</span>
                        </label>

                        <label v-if="queueStatus?.is_session_active" class="mt-4 block">
                            <span class="text-xs font-extrabold uppercase tracking-wide text-muted">NO.WA (BISA DIKOSONGKAN)</span>
                            <input
                                v-model="customerPhone"
                                type="tel"
                                inputmode="tel"
                                maxlength="30"
                                placeholder="08123456789"
                                :aria-invalid="Boolean(queueFieldErrors.customer_phone)"
                                class="mt-2 block min-h-[52px] w-full rounded-xl border border-line bg-white px-4 text-sm font-medium text-ink outline-none transition-colors placeholder:font-normal placeholder:text-stone-400 focus:border-info-600 focus:ring-2 focus:ring-info-100"
                            >
                            <span v-if="queueFieldErrors.customer_phone" class="mt-1 block text-xs font-semibold text-rose-700">{{ queueFieldErrors.customer_phone }}</span>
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
                        class="mt-4 min-h-[54px] w-full rounded-xl bg-success-600 text-base font-extrabold uppercase text-white shadow-sm transition-colors active:bg-success-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-success-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:bg-stone-300 disabled:text-stone-600"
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
        </template>

        <template #footer>
            <footer class="mt-8 border-t border-line bg-white px-5 py-7 text-center sm:px-7">
                <p class="text-xs text-muted">Pemilik atau pengelola toko?</p>
                <a :href="merchantLoginUrl" class="mt-2 inline-flex min-h-[44px] items-center justify-center rounded-xl border border-brand-200 bg-brand-50 px-4 text-sm font-extrabold text-brand-700 transition hover:bg-brand-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2">Login sebagai Merchant</a>
                <p class="mt-4 text-[11px] text-stone-400">TAPZY · Antrean lebih rapi, layanan lebih nyaman.</p>
            </footer>
        </template>
    </AppShell>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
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
const merchantLoginUrl = computed(() => `/merchant/login?store_token=${encodeURIComponent(token.value)}`);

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
const queueFieldErrors = ref({});
const queueKey = ref(null);
const activationOpen = ref(false);
const activationSubmitting = ref(false);
const activationError = ref(null);
const activationForm = reactive({
    activation_code: '',
    name: '',
    username: '',
    store_name: '',
    store_phone: '',
    store_address: '',
    password: '',
    password_confirmation: '',
});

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

const isStoreOpen = computed(() => Boolean(queueStatus.value?.is_session_active));
const storeInitials = computed(() => {
    const words = String(store.value?.name ?? 'TAPZY').trim().split(/\s+/).filter(Boolean);

    return words.slice(0, 2).map((word) => word[0]).join('').toUpperCase() || 'TZ';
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
    queueFieldErrors.value = {};
    queueKey.value = null;
    activationOpen.value = false;
    activationSubmitting.value = false;
    activationError.value = null;
    Object.assign(activationForm, {
        activation_code: '',
        name: '',
        username: '',
        store_name: '',
        store_phone: '',
        store_address: '',
        password: '',
        password_confirmation: '',
    });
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

        if (store.value.merchant_activation_available) {
            activationForm.store_name = store.value.name;
            loading.value = false;
            return;
        }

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

async function activateMerchant() {
    if (activationSubmitting.value) return;

    activationSubmitting.value = true;
    activationError.value = null;

    try {
        await api.post(`/merchant/activation/${encodeURIComponent(token.value)}`, activationForm);
        window.location.assign('/merchant');
    } catch (requestError) {
        const messages = Object.values(requestError?.response?.data?.errors ?? {}).flat();
        activationError.value = messages[0]
            ?? requestError?.response?.data?.message
            ?? 'Aktivasi belum berhasil. Periksa data lalu coba lagi.';
    } finally {
        activationSubmitting.value = false;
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
    queueFieldErrors.value = {};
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
            const errors = requestError?.response?.data?.errors ?? {};
            queueFieldErrors.value = {
                customer_name: errors.customer_name?.[0] ?? null,
                customer_phone: errors.customer_phone?.[0] ?? null,
            };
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
