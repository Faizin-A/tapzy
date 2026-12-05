<template>
    <section class="mx-auto max-w-2xl">
        <div class="mb-4 flex items-center gap-3">
            <button type="button" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-line bg-white text-muted hover:bg-canvas hover:text-ink" aria-label="Kembali" @click="router.back()">
                <AppIcon name="arrow-left" size="sm" />
            </button>
            <div class="min-w-0 flex-1">
                <p class="merchant-eyebrow">Detail antrean</p>
                <h1 class="merchant-page-title mt-0.5 truncate">{{ queue?.formatted_number || 'Antrean' }}</h1>
            </div>
            <button type="button" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-line bg-white text-muted hover:bg-canvas hover:text-ink" aria-label="Muat ulang detail" :disabled="loading" @click="load">
                <AppIcon name="refresh" size="sm" />
            </button>
        </div>

        <div v-if="loading" class="space-y-3">
            <div class="merchant-card h-40 merchant-skeleton" />
            <div class="merchant-card h-48 merchant-skeleton" />
        </div>

        <div v-else-if="loadError && !queue" class="rounded-2xl border border-brand-200 bg-brand-50 p-5 text-sm text-brand-700">
            <p>{{ loadError }}</p>
            <button type="button" class="mt-3 font-bold underline" @click="load">Coba lagi</button>
        </div>

        <template v-else-if="queue">
            <p v-if="loadError" role="alert" class="mb-3 rounded-2xl border border-brand-200 bg-brand-50 p-3 text-sm text-brand-700">{{ loadError }}</p>

            <QueueDetailPanel :queue="queue" :store-name="storeName" :payment-updating="paymentUpdating" @update-payment="updatePaymentStatus" />

            <div v-if="actions.length || (['called', 'in_service'].includes(queue.status) && audioSupported)" class="mt-4 flex flex-wrap gap-2">
                <button
                    v-for="action in actions"
                    :key="action.key"
                    type="button"
                    class="rounded-xl px-4 py-3 text-xs font-extrabold uppercase tracking-wide disabled:cursor-not-allowed"
                    :class="queueActionClass(action.tone)"
                    :disabled="actionLoading"
                    :aria-busy="pendingAction === action.key"
                    @click="perform(action.key)"
                >
                    {{ pendingAction === action.key ? 'Memproses...' : action.label }}
                </button>
                <button
                    v-if="['called', 'in_service'].includes(queue.status) && audioSupported"
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-4 py-3 text-xs font-extrabold uppercase tracking-wide text-white transition-colors hover:bg-brand-700 disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="actionLoading || announcing"
                    :aria-busy="announcing"
                    @click="replayVoice"
                >
                    <AppIcon name="volume-on" size="xs" />
                    {{ announcing ? 'Memanggil suara...' : 'Panggil lagi' }}
                </button>
                <a
                    v-if="whatsAppLink"
                    :href="whatsAppLink"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-1.5 rounded-xl border border-success-400 bg-success-600 px-4 py-3 text-xs font-extrabold uppercase tracking-wide text-white transition-colors hover:bg-success-700"
                >
                    <AppIcon name="message" size="xs" />
                    Hubungi
                </a>
            </div>
        </template>

        <ConfirmDialog
            :open="confirmState.open"
            :title="confirmState.key === 'cancel' ? 'Batalkan antrean?' : 'Selesaikan antrean?'"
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
import { useRoute, useRouter } from 'vue-router';
import { callQueue, cancelQueue, completeQueue, errorMessage, getQueue, skipQueue, startQueue, updateQueueOrderPayment } from '../api';
import AppIcon from '../components/AppIcon.vue';
import ConfirmDialog from '../components/ConfirmDialog.vue';
import QueueDetailPanel from '../components/QueueDetailPanel.vue';
import { useMerchantContext } from '../composables/useMerchantContext';
import { useQueueRealtimeRefresh } from '../composables/useQueueRealtimeRefresh';
import { createQueueActions } from '../queueActionFlow';
import { announceQueue, isAudioSupported, isSoundEnabled, subscribeAnnouncerState, unlockAudio } from '../queueAnnouncer';
import { queueActionClass, queueActions } from '../queueDisplay';
import { useToast } from '../toast';
import { normalizeWhatsAppNumber, whatsappUrl } from '../whatsapp';

const route = useRoute();
const router = useRouter();
const { storeName, refresh: refreshContext } = useMerchantContext();
const toast = useToast();
const queue = ref(null);
const loading = ref(true);
const loadError = ref('');
const actionLoading = ref(false);
const pendingAction = ref(null);
const paymentUpdating = ref(false);
const confirmState = reactive({ open: false, key: '' });
const audioSupported = isAudioSupported();
const announcing = ref(false);
let unsubscribeAnnouncer = null;
const actions = computed(() => queueActions(queue.value?.status));
const whatsAppLink = computed(() => {
    if (!queue.value?.customer_phone || !normalizeWhatsAppNumber(queue.value.customer_phone)) {
        return null;
    }
    const msg = `Halo! Kami dari ${storeName.value || 'toko'}. Nomor antrean Anda adalah ${queue.value.formatted_number ?? ''}. Silakan menuju konter sekarang. Terima kasih.`;
    return whatsappUrl(queue.value.customer_phone, msg);
});
const confirmMessage = computed(() => confirmState.key === 'cancel'
    ? `Antrean ${queue.value?.formatted_number ?? ''} akan dibatalkan dan tidak dapat dikembalikan.`
    : `Antrean ${queue.value?.formatted_number ?? ''} akan ditandai selesai.`);

const actionHandlers = {
    call: callQueue,
    start: startQueue,
    skip: skipQueue,
    cancel: cancelQueue,
    complete: completeQueue,
};

const queueActionsFlow = createQueueActions({
    handlers: actionHandlers,
    refresh: load,
    onPending: (target, key) => {
        actionLoading.value = true;
        pendingAction.value = key;
    },
    onIdle: () => {
        actionLoading.value = false;
        pendingAction.value = null;
    },
    onSuccess: (message, data, key, target) => {
        toast.success(message);
        refreshContext({ silent: true });
        if (isSoundEnabled() && key === 'call') {
            announceQueue(data?.formatted_number ? data : target);
        }
    },
    onError: (exception) => {
        toast.error(errorMessage(exception));
    },
});

async function load() {
    try {
        queue.value = await getQueue(route.params.id);
        loadError.value = '';
    } catch (exception) {
        loadError.value = errorMessage(exception);
    } finally {
        loading.value = false;
    }
}

useQueueRealtimeRefresh(load);

function perform(key) {
    if (actionLoading.value || !actionHandlers[key] || !queue.value) return;

    if (['cancel', 'complete'].includes(key)) {
        confirmState.open = true;
        confirmState.key = key;
        return;
    }

    if (key === 'call' && isSoundEnabled()) {
        unlockAudio();
    }

    queueActionsFlow.run(queue.value, key);
}

function closeConfirm() {
    confirmState.open = false;
    confirmState.key = '';
}

function runConfirmed() {
    const key = confirmState.key;
    closeConfirm();
    if (key && queue.value) queueActionsFlow.run(queue.value, key);
}

function replayVoice() {
    if (!queue.value || announcing.value) return;
    unlockAudio();
    announceQueue(queue.value, { force: true, waitIfBusy: true });
}

async function updatePaymentStatus(targetQueue, paymentStatus) {
    if (!targetQueue?.id || paymentUpdating.value) return;
    paymentUpdating.value = true;
    try {
        await updateQueueOrderPayment(targetQueue.id, paymentStatus);
        toast.success(paymentStatus === 'paid' ? 'Pesanan ditandai sudah dibayar.' : 'Pesanan ditandai belum dibayar.');
        await load();
    } catch (exception) {
        toast.error(errorMessage(exception));
    } finally {
        paymentUpdating.value = false;
    }
}

onMounted(() => {
    unsubscribeAnnouncer = subscribeAnnouncerState((state) => {
        announcing.value = state;
    });
});

onUnmounted(() => {
    unsubscribeAnnouncer?.();
});
</script>
