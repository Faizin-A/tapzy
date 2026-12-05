<template>
    <section>
        <div class="mb-4 flex items-end justify-between gap-4">
            <div>
                <p class="merchant-eyebrow">Operasional hari ini</p>
                <h1 class="merchant-page-title mt-1">Daftar antrean</h1>
            </div>
            <RouterLink to="/queues/manual" class="merchant-btn-secondary px-3 py-2 text-xs">
                <AppIcon name="plus" size="sm" :stroke-width="2.2" />
                Tambah
            </RouterLink>
        </div>

        <p v-if="loadError" role="alert" class="mb-3 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800">
            {{ loadError }}
            <button type="button" class="ml-1 font-bold underline" @click="refreshAll">Coba lagi</button>
        </p>

        <QueueCurrentPanel
            :queue="currentQueue"
            :store-name="storeName"
            :busy="actionLoading"
            :pending-action="pendingAction"
            :session-active="hasActiveSession"
            :sound-enabled="soundEnabled"
            :audio-supported="audioSupported"
            :announcing="announcing"
            @update-payment="updatePaymentStatus"
            @action="perform"
            @call-next="callNext"
            @open-detail="openDetail"
            @toggle-sound="toggleSound"
            @test-sound="handleTestSpeaker"
            @replay-voice="replayVoice"
        />

        <div class="mt-4 grid grid-cols-2 gap-1 rounded-xl border border-line bg-white p-1" role="tablist" aria-label="Daftar antrean">
            <button
                v-for="tab in tabs"
                :key="tab.value"
                type="button"
                role="tab"
                :aria-selected="activeTab === tab.value"
                class="flex items-center justify-center gap-2 rounded-lg px-3 py-2.5 text-sm font-medium transition-colors"
                :class="activeTab === tab.value ? 'bg-brand-50 text-brand-700' : 'text-muted hover:bg-canvas hover:text-ink'"
                @click="activeTab = tab.value"
            >
                {{ tab.label }}
                <span class="font-mono text-xs tabular-nums" :class="activeTab === tab.value ? 'text-brand-700' : 'text-muted'">
                    {{ tab.value === 'active' ? activeTotal : completedTotal }}
                </span>
            </button>
        </div>

        <div v-if="loading" class="mt-3 space-y-2.5" aria-label="Memuat antrean">
            <div v-for="index in 3" :key="index" class="merchant-card h-28 merchant-skeleton" />
        </div>

        <div v-else-if="!rows.length" class="mt-3 merchant-card px-5 py-8 text-center">
            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-canvas text-stone-400">
                <AppIcon :name="activeTab === 'completed' ? 'check' : 'users'" size="lg" />
            </span>
            <h2 class="mt-3 text-base font-bold text-ink">{{ emptyTitle }}</h2>
            <p class="mx-auto mt-1 max-w-xs text-sm leading-6 text-muted">{{ emptyMessage }}</p>
            <RouterLink v-if="!hasActiveSession" to="/reset" class="merchant-btn-primary mt-4 inline-flex">
                <AppIcon name="plus" size="sm" />
                Buka sesi antrean
            </RouterLink>
            <RouterLink v-else-if="activeTab === 'active'" to="/queues/manual" class="merchant-btn-primary mt-4 inline-flex">
                <AppIcon name="plus" size="sm" />
                Tambah antrean
            </RouterLink>
        </div>

        <div v-else class="mt-3 space-y-2.5">
            <article v-for="queue in rows" :key="queue.id" class="merchant-card p-4">
                <div class="flex items-start gap-3">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl font-mono text-sm font-medium tabular-nums" :class="numberClass(queue.status)">
                        {{ shortNumber(queue.formatted_number) }}
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <p class="font-mono text-sm font-medium tabular-nums text-ink">{{ queue.formatted_number }}</p>
                            <span class="inline-flex rounded-md px-2 py-1 text-xs font-medium" :class="queueStatusClass(queue.status)">
                                {{ queueStatusLabel(queue.status) }}
                            </span>
                            <span v-if="queue.has_order" class="inline-flex items-center gap-1 rounded-md bg-canvas px-2 py-1 text-xs font-medium text-muted">
                                <AppIcon name="bag" size="xs" /> Pesanan
                            </span>
                            <span v-if="queue.order" class="inline-flex rounded-md px-2 py-1 text-[10px] font-extrabold" :class="queue.order.payment_status === 'paid' ? 'bg-success-50 text-success-800' : 'bg-warning-50 text-warning-800'">
                                {{ queue.order.payment_status === 'paid' ? 'SUDAH BAYAR' : 'BELUM BAYAR' }}
                            </span>
                        </div>
                        <p class="mt-1 truncate text-sm font-medium text-ink">{{ queue.customer_name || 'Pelanggan tanpa nama' }}</p>
                        <p class="mt-0.5 truncate text-xs text-muted">
                            {{ formatTime(queue.created_at) }}
                            <template v-if="queue.queue_notes"> · {{ queue.queue_notes }}</template>
                        </p>
                    </div>
                    <button type="button" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-line text-muted transition-colors hover:bg-canvas hover:text-ink" aria-label="Lihat detail antrean" @click="openDetail(queue)">
                        <AppIcon name="chevron-right" size="sm" />
                    </button>
                </div>

                <div v-if="queue.order" class="mt-2.5">
                    <button
                        type="button"
                        class="flex w-full items-center justify-between rounded-xl bg-canvas px-3 py-2 text-xs font-bold text-ink transition-colors hover:bg-stone-200/70"
                        @click="toggleRowOrder(queue.id)"
                    >
                        <span class="flex items-center gap-1.5">
                            <AppIcon name="bag" size="xs" />
                            <span>{{ isRowOrderOpen(queue.id) ? 'Sembunyikan pesanan' : 'Lihat pesanan' }}</span>
                            <span class="font-mono text-xs tabular-nums text-muted">{{ queue.order.total_items }} item</span>
                        </span>
                        <span class="flex items-center gap-1 font-mono font-medium tabular-nums text-brand-700">
                            {{ formatCurrency(queue.order.total_price) }}
                            <AppIcon :name="isRowOrderOpen(queue.id) ? 'chevron-up' : 'chevron-down'" size="xs" />
                        </span>
                    </button>

                    <div v-if="isRowOrderOpen(queue.id)" class="mt-2 space-y-2 rounded-xl border border-line bg-canvas/60 p-3 text-xs">
                        <div class="flex items-center justify-between gap-2 rounded-lg bg-white px-3 py-2">
                            <span class="rounded-full px-2.5 py-1 text-[10px] font-extrabold" :class="queue.order.payment_status === 'paid' ? 'bg-success-50 text-success-800' : 'bg-warning-50 text-warning-800'">
                                {{ queue.order.payment_status === 'paid' ? 'SUDAH BAYAR' : 'BELUM BAYAR' }}
                            </span>
                            <button
                                type="button"
                                class="rounded-lg px-2.5 py-1.5 text-xs font-extrabold disabled:opacity-50"
                                :class="queue.order.payment_status === 'paid' ? 'border border-warning-200 text-warning-800 hover:bg-warning-50' : 'bg-success-600 text-white hover:bg-success-700'"
                                :disabled="paymentUpdating"
                                @click="updatePaymentStatus(queue, queue.order.payment_status === 'paid' ? 'unpaid' : 'paid')"
                            >{{ paymentUpdating ? 'Menyimpan...' : queue.order.payment_status === 'paid' ? 'Ubah status' : 'Tandai SUDAH BAYAR' }}</button>
                        </div>
                        <ul v-if="queue.order.items?.length" class="divide-y divide-line">
                            <li v-for="item in queue.order.items" :key="item.id" class="flex items-start justify-between gap-3 py-2 first:pt-0 last:pb-0">
                                <div class="min-w-0">
                                    <p class="font-semibold text-ink">{{ item.product_name }}</p>
                                    <p class="mt-0.5 text-[0.6875rem] text-muted">{{ item.quantity }} × {{ formatCurrency(item.unit_price) }}</p>
                                    <p v-if="item.notes" class="mt-0.5 text-xs text-muted">Catatan: {{ item.notes }}</p>
                                </div>
                                <span class="shrink-0 font-bold text-ink">{{ formatCurrency(item.subtotal) }}</span>
                            </li>
                        </ul>
                        <p v-else class="text-muted">Rincian menu sedang dimuat...</p>

                        <p v-if="queue.order.notes" class="rounded-lg bg-white p-2 text-[0.6875rem] leading-4 text-stone-700 border border-line">
                            <span class="font-bold text-ink">Catatan:</span> {{ queue.order.notes }}
                        </p>
                    </div>
                </div>

                <p v-if="queue.order?.payment_status === 'unpaid'" class="mt-2 rounded-lg border border-warning-200 bg-warning-50 px-3 py-2 text-xs font-semibold text-warning-800" role="status">
                    Belum dibayar — tandai lunas sebelum memanggil atau melayani antrean.
                </p>

                <div v-if="queueActions(queue.status).length" class="mt-3 flex flex-wrap gap-1.5 border-t border-line/80 pt-3">
                    <button
                        v-for="action in queueActions(queue.status)"
                        :key="action.key"
                        type="button"
                        class="rounded-lg px-3 py-2 text-sm font-medium disabled:cursor-not-allowed"
                        :class="queueActionClass(action.tone)"
                        :disabled="actionLoading || (queue.order?.payment_status === 'unpaid' && ['call', 'start', 'complete'].includes(action.key))"
                        :aria-busy="isPending(queue, action.key)"
                        @click="perform(queue, action.key)"
                    >
                        {{ isPending(queue, action.key) ? 'Memproses...' : action.label }}
                    </button>
                    <a
                        v-if="queueWhatsAppUrl(queue)"
                        :href="queueWhatsAppUrl(queue)"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-1 rounded-lg border border-success-200 bg-success-50 px-3 py-2 text-sm font-medium text-success-700 transition-colors hover:bg-success-100"
                    >
                        <AppIcon name="message" size="xs" />
                        Hubungi
                    </a>
                </div>
            </article>
        </div>

        <p v-if="!loading && visibleMeta && visibleMeta.total > visibleLoaded" class="mt-4 text-center text-xs text-muted">
            Menampilkan {{ visibleLoaded }} dari {{ visibleMeta.total }} antrean.
        </p>

        <QueueDetailModal
            :open="detailOpen"
            :queue="detailQueue"
            :store-name="storeName"
            :loading="detailLoading"
            :error="detailError"
            :action-loading="actionLoading"
            :pending-action="pendingAction"
            :audio-supported="audioSupported"
            :announcing="announcing"
            :payment-updating="paymentUpdating"
            @close="closeDetail"
            @retry="detailQueue && loadDetail(detailQueue.id)"
            @action="perform"
            @replay-voice="replayVoice"
            @update-payment="updatePaymentStatus"
        />

        <ConfirmDialog
            :open="confirmState.open"
            :title="confirmTitle"
            :message="confirmMessage"
            :confirm-label="confirmState.key === 'cancel' ? 'Ya, batalkan' : 'Ya, selesaikan'"
            cancel-label="Tidak"
            @cancel="closeConfirm"
            @confirm="runConfirmed"
        />
    </section>
</template>

<script setup>
import { computed, onMounted, onUnmounted, reactive, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { callNextQueue, callQueue, cancelQueue, completeQueue, errorMessage, getQueue, listQueues, skipQueue, startQueue, updateQueueOrderPayment } from '../api';
import AppIcon from '../components/AppIcon.vue';
import ConfirmDialog from '../components/ConfirmDialog.vue';
import QueueCurrentPanel from '../components/QueueCurrentPanel.vue';
import QueueDetailModal from '../components/QueueDetailModal.vue';
import { useMerchantContext } from '../composables/useMerchantContext';
import { useQueueRealtimeRefresh } from '../composables/useQueueRealtimeRefresh';
import { createQueueActions } from '../queueActionFlow';
import { announceQueue, isAudioSupported, isSoundEnabled, setSoundEnabled, stopAnnouncement, subscribeAnnouncerState, testSpeaker, unlockAudio } from '../queueAnnouncer';
import { formatCurrency, queueActionClass, queueActions, queueStatusClass, queueStatusLabel } from '../queueDisplay';
import { useToast } from '../toast';
import { normalizeWhatsAppNumber, whatsappUrl } from '../whatsapp';

const tabs = [
    { value: 'active', label: 'Antrian' },
    { value: 'completed', label: 'Selesai' },
];
const { storeName, hasActiveSession, refresh: refreshContext } = useMerchantContext();
const toast = useToast();
const activeTab = ref('active');
const activeQueues = ref([]);
const completedQueues = ref([]);
const activeMeta = ref(null);
const completedMeta = ref(null);
const loading = ref(true);
const loadError = ref('');
const actionLoading = ref(false);
const pendingAction = ref(null);
const detailOpen = ref(false);
const detailQueue = ref(null);
const detailLoading = ref(false);
const detailError = ref('');
const confirmState = reactive({ open: false, queue: null, key: '' });
const expandedRowOrders = ref(new Set());
const soundEnabled = ref(isSoundEnabled());
const audioSupported = isAudioSupported();
const announcing = ref(false);
const paymentUpdating = ref(false);
let unsubscribeAnnouncer = null;
let detailRequestId = 0;

function toggleRowOrder(queueId) {
    if (expandedRowOrders.value.has(queueId)) {
        expandedRowOrders.value.delete(queueId);
    } else {
        expandedRowOrders.value.add(queueId);
    }
}

function isRowOrderOpen(queueId) {
    return expandedRowOrders.value.has(queueId);
}

const currentQueue = computed(() => activeQueues.value.find((queue) => queue.status === 'in_service') ?? activeQueues.value.find((queue) => queue.status === 'called') ?? null);
const activeRows = computed(() => activeQueues.value.filter((queue) => queue.id !== currentQueue.value?.id));
const rows = computed(() => (activeTab.value === 'active' ? activeRows.value : completedQueues.value));
const activeTotal = computed(() => activeMeta.value?.total ?? activeQueues.value.length);
const completedTotal = computed(() => completedMeta.value?.total ?? completedQueues.value.length);
const visibleMeta = computed(() => (activeTab.value === 'active' ? activeMeta.value : completedMeta.value));
const visibleLoaded = computed(() => (activeTab.value === 'active' ? activeQueues.value.length : completedQueues.value.length));
const emptyTitle = computed(() => {
    if (activeTab.value === 'completed') return 'Belum ada antrean selesai';
    if (!hasActiveSession.value) return 'Sesi antrean belum dibuka';
    return 'Antrean masih kosong';
});
const emptyMessage = computed(() => {
    if (activeTab.value === 'completed') return 'Antrean yang selesai atau dibatalkan akan tampil di sini.';

    return currentQueue.value
        ? 'Tidak ada antrean menunggu atau dilewati saat ini.'
        : !hasActiveSession.value
            ? 'Buka sesi melalui tombol Sesi di header, lalu mulai terima antrean pelanggan.'
            : 'Tambahkan antrean manual atau tunggu pelanggan mengambil antrean.';
});
const confirmTitle = computed(() => (confirmState.key === 'cancel' ? 'Batalkan antrean?' : 'Selesaikan antrean?'));
const confirmMessage = computed(() => {
    const number = confirmState.queue?.formatted_number ?? '';
    return confirmState.key === 'cancel'
        ? `Antrean ${number} akan dibatalkan dan tidak dapat dikembalikan.`
        : `Antrean ${number} akan ditandai selesai. Pastikan pelayanan sudah tuntas.`;
});

const actionHandlers = {
    call: callQueue,
    start: startQueue,
    skip: skipQueue,
    cancel: cancelQueue,
    complete: completeQueue,
    next: callNextQueue,
};

const queueActionsFlow = createQueueActions({
    handlers: actionHandlers,
    refresh: refreshAll,
    onPending: (queue, key) => {
        actionLoading.value = true;
        pendingAction.value = { queueId: queue.id ?? null, key };
    },
    onIdle: () => {
        actionLoading.value = false;
        pendingAction.value = null;
    },
    onSuccess: (message, data, key, queue) => {
        toast.success(message);
        refreshContext({ silent: true });
        if (soundEnabled.value && (key === 'next' || key === 'call')) {
            announceQueue(data?.formatted_number ? data : queue);
        }
    },
    onError: (exception) => {
        toast.error(errorMessage(exception));
    },
});

async function load({ silent = false } = {}) {
    if (!silent) loading.value = true;

    try {
        const [activeResponse, completedResponse] = await Promise.all([
            listQueues({ tab: 'active', per_page: 100 }),
            listQueues({ tab: 'completed', per_page: 100 }),
        ]);

        activeQueues.value = activeResponse.data ?? [];
        activeMeta.value = activeResponse.meta ?? null;
        completedQueues.value = completedResponse.data ?? [];
        completedMeta.value = completedResponse.meta ?? null;
        loadError.value = '';
    } catch (exception) {
        loadError.value = errorMessage(exception);
    } finally {
        loading.value = false;
    }
}

async function refreshAll() {
    await Promise.all([load({ silent: true }), refreshContext({ silent: true })]);

    if (detailOpen.value && detailQueue.value) {
        await loadDetail(detailQueue.value.id, true);
    }
}

useQueueRealtimeRefresh(() => load({ silent: true }));

function handleSessionChanged() {
    load({ silent: true });
}

onMounted(() => {
    window.addEventListener('merchant:session-changed', handleSessionChanged);
    unsubscribeAnnouncer = subscribeAnnouncerState((state) => {
        announcing.value = state;
    });
});
onUnmounted(() => {
    window.removeEventListener('merchant:session-changed', handleSessionChanged);
    unsubscribeAnnouncer?.();
    stopAnnouncement();
});

async function loadDetail(id, silent = false) {
    const requestId = ++detailRequestId;

    if (!silent) {
        detailLoading.value = true;
        detailError.value = '';
    }

    try {
        const queue = await getQueue(id);
        if (requestId === detailRequestId) {
            detailQueue.value = queue;
            detailError.value = '';
        }
    } catch (exception) {
        if (requestId === detailRequestId) detailError.value = errorMessage(exception);
    } finally {
        if (requestId === detailRequestId && !silent) detailLoading.value = false;
    }
}

function openDetail(queue) {
    detailQueue.value = queue;
    detailOpen.value = true;
    loadDetail(queue.id);
}

function closeDetail() {
    detailRequestId++;
    detailOpen.value = false;
    detailQueue.value = null;
    detailLoading.value = false;
    detailError.value = '';
}

function isPending(queue, key) {
    return pendingAction.value?.queueId === queue.id && pendingAction.value?.key === key;
}

function perform(queue, key) {
    if (actionLoading.value || !actionHandlers[key]) return;

    if (['cancel', 'complete'].includes(key)) {
        confirmState.open = true;
        confirmState.queue = queue;
        confirmState.key = key;
        return;
    }

    if (key === 'call' && soundEnabled.value) {
        unlockAudio();
    }

    queueActionsFlow.run(queue, key);
}

function closeConfirm() {
    confirmState.open = false;
    confirmState.queue = null;
    confirmState.key = '';
}

function runConfirmed() {
    const { queue, key } = confirmState;
    closeConfirm();
    if (queue && key) queueActionsFlow.run(queue, key);
}

function callNext() {
    if (actionLoading.value || !hasActiveSession.value) return;
    if (soundEnabled.value) {
        unlockAudio();
    }
    queueActionsFlow.run({ id: null, formatted_number: null }, 'next');
}

function toggleSound() {
    const next = !soundEnabled.value;
    soundEnabled.value = setSoundEnabled(next);
    if (!next) {
        stopAnnouncement();
        toast.success('Suara panggilan dinonaktifkan.');
    } else {
        unlockAudio();
        toast.success('Suara panggilan diaktifkan.');
    }
}

function handleTestSpeaker() {
    if (announcing.value) return;
    testSpeaker();
}

function replayVoice(queue) {
    if (!queue || announcing.value) return;
    unlockAudio();
    announceQueue(queue, { force: true, waitIfBusy: true });
}

async function updatePaymentStatus(queue, paymentStatus) {
    if (!queue?.id || paymentUpdating.value) return;
    paymentUpdating.value = true;
    try {
        const updated = await updateQueueOrderPayment(queue.id, paymentStatus);
        toast.success(paymentStatus === 'paid' ? 'Pesanan ditandai sudah dibayar.' : 'Pesanan ditandai belum dibayar.');
        if (updated) {
            if (detailQueue.value?.id === queue.id) detailQueue.value = updated;
            activeQueues.value = activeQueues.value.map((item) => item.id === queue.id ? updated : item);
            completedQueues.value = completedQueues.value.map((item) => item.id === queue.id ? updated : item);
        }
        await refreshAll();
    } catch (exception) {
        toast.error(errorMessage(exception));
    } finally {
        paymentUpdating.value = false;
    }
}

function formatTime(value) {
    return value ? new Date(value).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) : '—';
}

function shortNumber(value) {
    return String(value ?? '').split('-').pop() || '—';
}

function queueWhatsAppUrl(queue) {
    if (!queue?.customer_phone || !normalizeWhatsAppNumber(queue.customer_phone)) {
        return null;
    }
    const msg = `Halo! Kami dari ${storeName.value || 'toko'}. Nomor antrean Anda adalah ${queue.formatted_number ?? ''}. Silakan menuju konter sekarang. Terima kasih.`;
    return whatsappUrl(queue.customer_phone, msg);
}

function numberClass(status) {
    return {
        waiting: 'bg-stone-100 text-stone-700',
        called: 'bg-brand-50 text-brand-700',
        in_service: 'bg-success-50 text-success-700',
        skipped: 'bg-warning-50 text-warning-700',
        completed: 'bg-canvas text-stone-500',
        cancelled: 'bg-stone-100 text-stone-600',
    }[status] ?? 'bg-canvas text-stone-500';
}
</script>
