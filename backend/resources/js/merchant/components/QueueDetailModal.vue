<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="open"
                class="fixed inset-0 z-50 flex items-end justify-center bg-ink/45 backdrop-blur-[2px] sm:items-center sm:p-6"
                role="dialog"
                aria-modal="true"
                aria-label="Detail antrean"
                @click.self="$emit('close')"
            >
                <div class="flex max-h-[92dvh] w-full max-w-2xl flex-col overflow-hidden rounded-t-3xl bg-canvas shadow-float sm:max-h-[88dvh] sm:rounded-3xl">
                    <div class="flex justify-center pt-2 sm:hidden">
                        <span class="h-1 w-10 rounded-full bg-stone-300" />
                    </div>
                    <header class="flex items-center justify-between gap-4 px-4 pb-3 pt-2 sm:px-6 sm:pt-5">
                        <div>
                            <p class="merchant-eyebrow">Detail antrean</p>
                            <h2 class="text-lg font-extrabold tracking-tight text-ink">{{ queue?.formatted_number || 'Memuat...' }}</h2>
                        </div>
                        <button type="button" class="flex h-10 w-10 items-center justify-center rounded-xl border border-line bg-white text-muted hover:bg-stone-50" aria-label="Tutup detail" @click="$emit('close')">
                            <AppIcon name="close" size="sm" />
                        </button>
                    </header>

                    <div class="overflow-y-auto overscroll-contain px-4 pb-[max(1rem,env(safe-area-inset-bottom))] sm:px-6 sm:pb-6">
                        <div v-if="loading" class="space-y-3">
                            <div class="merchant-card h-40 merchant-skeleton" />
                            <div class="merchant-card h-32 merchant-skeleton" />
                        </div>
                        <div v-else-if="error" class="rounded-2xl border border-brand-200 bg-brand-50 p-5 text-sm text-brand-700">
                            <p>{{ error }}</p>
                            <button type="button" class="mt-3 font-bold underline" @click="$emit('retry')">Coba lagi</button>
                        </div>
                        <template v-else-if="queue">
                            <QueueDetailPanel :queue="queue" :store-name="storeName" :payment-updating="paymentUpdating" @update-payment="(targetQueue, status) => emit('update-payment', targetQueue, status)" />
                            <div v-if="actions.length || (['called', 'in_service'].includes(queue.status) && audioSupported)" class="mt-4 flex flex-wrap gap-2">
                                <button
                                    v-for="action in actions"
                                    :key="action.key"
                                    type="button"
                                    class="rounded-xl px-4 py-3 text-xs font-extrabold uppercase tracking-wide disabled:cursor-not-allowed"
                                    :class="queueActionClass(action.tone)"
                                    :disabled="actionLoading"
                                    :aria-busy="isPending(action.key)"
                                    @click="$emit('action', queue, action.key)"
                                >
                                    {{ isPending(action.key) ? 'Memproses...' : action.label }}
                                </button>
                                <button
                                    v-if="['called', 'in_service'].includes(queue.status) && audioSupported"
                                    type="button"
                                    class="inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-4 py-3 text-xs font-extrabold uppercase tracking-wide text-white transition-colors hover:bg-brand-700 disabled:cursor-not-allowed disabled:opacity-50"
                                    :disabled="actionLoading || announcing"
                                    :aria-busy="announcing"
                                    @click="$emit('replay-voice', queue)"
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
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<script setup>
import { computed, onUnmounted, watch } from 'vue';
import AppIcon from './AppIcon.vue';
import QueueDetailPanel from './QueueDetailPanel.vue';
import { queueActionClass, queueActions } from '../queueDisplay';
import { normalizeWhatsAppNumber, whatsappUrl } from '../whatsapp';

const props = defineProps({
    open: { type: Boolean, default: false },
    queue: { type: Object, default: null },
    storeName: { type: String, default: '' },
    loading: { type: Boolean, default: false },
    error: { type: String, default: '' },
    actionLoading: { type: Boolean, default: false },
    pendingAction: { type: Object, default: null },
    audioSupported: { type: Boolean, default: true },
    announcing: { type: Boolean, default: false },
    paymentUpdating: { type: Boolean, default: false },
});

const emit = defineEmits(['close', 'retry', 'action', 'replay-voice', 'update-payment']);

const actions = computed(() => queueActions(props.queue?.status));
const whatsAppLink = computed(() => {
    if (!props.queue?.customer_phone || !normalizeWhatsAppNumber(props.queue.customer_phone)) {
        return null;
    }
    const msg = `Halo! Kami dari ${props.storeName || 'toko'}. Nomor antrean Anda adalah ${props.queue.formatted_number ?? ''}. Silakan menuju konter sekarang. Terima kasih.`;
    return whatsappUrl(props.queue.customer_phone, msg);
});

function isPending(key) {
    return props.pendingAction?.key === key && props.pendingAction?.queueId === props.queue?.id;
}

function onKeydown(event) {
    if (event.key === 'Escape' && props.open) emit('close');
}

watch(
    () => props.open,
    (open) => {
        document.body.style.overflow = open ? 'hidden' : '';
        if (open) document.addEventListener('keydown', onKeydown);
        else document.removeEventListener('keydown', onKeydown);
    },
);

onUnmounted(() => {
    document.body.style.overflow = '';
    document.removeEventListener('keydown', onKeydown);
});
</script>
