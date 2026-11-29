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

        <p v-if="loadError" role="alert" class="mb-3 rounded-2xl border border-brand-200 bg-brand-50 p-3 text-sm text-brand-700">
            {{ loadError }}
            <button type="button" class="ml-1 font-bold underline" @click="refreshAll">Coba lagi</button>
        </p>

        <QueueCurrentPanel
            :queue="currentQueue"
            :store-name="storeName"
            :busy="actionLoading"
            :pending-action="pendingAction"
            :session-active="hasActiveSession"
            @action="perform"
            @call-next="callNext"
            @open-detail="openDetail"
        />

        <div class="mt-4 grid grid-cols-2 gap-1.5 rounded-2xl border border-line bg-white p-1.5 shadow-card" role="tablist" aria-label="Daftar antrean">
            <button
                v-for="tab in tabs"
                :key="tab.value"
                type="button"
                role="tab"
                :aria-selected="activeTab === tab.value"
                class="flex items-center justify-center gap-2 rounded-xl px-3 py-2.5 text-sm font-bold transition-colors"
                :class="activeTab === tab.value ? 'bg-ink text-white shadow-sm' : 'text-muted hover:bg-canvas hover:text-ink'"
                @click="activeTab = tab.value"
            >
                {{ tab.label }}
                <span class="rounded-full px-1.5 py-0.5 text-[0.625rem] font-extrabold" :class="activeTab === tab.value ? 'bg-white/15 text-white' : 'bg-canvas text-muted'">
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
            <article v-for="queue in rows" :key="queue.id" class="merchant-card p-3.5 sm:p-4">
                <div class="flex items-start gap-3">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl text-xs font-extrabold" :class="numberClass(queue.status)">
                        {{ shortNumber(queue.formatted_number) }}
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <p class="text-sm font-extrabold tracking-tight text-ink">{{ queue.formatted_number }}</p>
                            <span class="inline-flex rounded-full px-2 py-0.5 text-[0.625rem] font-bold ring-1 ring-inset" :class="queueStatusClass(queue.status)">
                                {{ queueStatusLabel(queue.status) }}
                            </span>
                            <span v-if="queue.has_order" class="inline-flex items-center gap-1 rounded-full bg-info-50 px-2 py-0.5 text-[0.625rem] font-bold text-info-700">
                                <AppIcon name="bag" size="xs" /> Pesanan
                            </span>
                        </div>
                        <p class="mt-1 truncate text-sm font-semibold text-stone-800">{{ queue.customer_name || 'Pelanggan tanpa nama' }}</p>
                        <p class="mt-0.5 truncate text-xs text-muted">
                            {{ formatTime(queue.created_at) }}
                            <template v-if="queue.queue_notes"> · {{ queue.queue_notes }}</template>
                        </p>
                    </div>
                    <button type="button" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-line text-muted hover:bg-canvas hover:text-ink" aria-label="Lihat detail antrean" @click="openDetail(queue)">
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
                            <span>{{ isRowOrderOpen(queue.id) ? 'Sembunyikan Pesanan' : 'Lihat Pesanan' }}</span>
                            <span class="rounded-full bg-white px-2 py-0.5 text-[0.625rem] font-bold text-muted border border-line">{{ queue.order.total_items }} item</span>
                        </span>
                        <span class="flex items-center gap-1 font-extrabold text-brand-600">
                            {{ formatCurrency(queue.order.total_price) }}
                            <AppIcon :name="isRowOrderOpen(queue.id) ? 'chevron-up' : 'chevron-down'" size="xs" />
                        </span>
                    </button>

                    <div v-if="isRowOrderOpen(queue.id)" class="mt-2 space-y-2 rounded-xl border border-line bg-canvas/60 p-3 text-xs">
                        <ul v-if="queue.order.items?.length" class="divide-y divide-line">
                            <li v-for="item in queue.order.items" :key="item.id" class="flex items-start justify-between gap-3 py-2 first:pt-0 last:pb-0">
                                <div class="min-w-0">
                                    <p class="font-semibold text-ink">{{ item.product_name }}</p>
                                    <p class="mt-0.5 text-[0.6875rem] text-muted">{{ item.quantity }} × {{ formatCurrency(item.unit_price) }}</p>
                                    <p v-if="item.notes" class="mt-0.5 text-[0.6875rem] italic text-warning-800">Catatan: {{ item.notes }}</p>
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

                <div v-if="queueActions(queue.status).length" class="mt-3 flex flex-wrap gap-1.5 border-t border-line/80 pt-3">
                    <button
                        v-for="action in queueActions(queue.status)"
                        :key="action.key"
                        type="button"
                        class="rounded-xl px-3 py-2 text-[0.6875rem] font-extrabold uppercase tracking-wide disabled:cursor-not-allowed"
                        :class="queueActionClass(action.tone)"
                        :disabled="actionLoading"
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
                        class="inline-flex items-center gap-1 rounded-xl border border-success-200 bg-success-50 px-3 py-2 text-[0.6875rem] font-extrabold uppercase tracking-wide text-success-700 hover:bg-success-100"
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
            @close="closeDetail"
            @retry="detailQueue && loadDetail(detailQueue.id)"
            @action="perform"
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
import { callNextQueue, callQueue, cancelQueue, completeQueue, errorMessage, getQueue, listQueues, skipQueue, startQueue } from '../api';
import AppIcon from '../components/AppIcon.vue';
import ConfirmDialog from '../components/ConfirmDialog.vue';
import QueueCurrentPanel from '../components/QueueCurrentPanel.vue';
import QueueDetailModal from '../components/QueueDetailModal.vue';
import { useMerchantContext } from '../composables/useMerchantContext';
import { useQueueRealtimeRefresh } from '../composables/useQueueRealtimeRefresh';
import { createQueueActions } from '../queueActionFlow';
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
    onSuccess: (message) => {
        toast.success(message);
        refreshContext({ silent: true });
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

onMounted(() => window.addEventListener('merchant:session-changed', handleSessionChanged));
onUnmounted(() => window.removeEventListener('merchant:session-changed', handleSessionChanged));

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
    queueActionsFlow.run({ id: null, formatted_number: null }, 'next');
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
        waiting: 'bg-info-50 text-info-700',
        called: 'bg-info-50 text-info-700',
        in_service: 'bg-success-50 text-success-700',
        skipped: 'bg-warning-50 text-warning-700',
        completed: 'bg-canvas text-stone-500',
        cancelled: 'bg-brand-50 text-brand-700',
    }[status] ?? 'bg-canvas text-stone-500';
}
</script>
