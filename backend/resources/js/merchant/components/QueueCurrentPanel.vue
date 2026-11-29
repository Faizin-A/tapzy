<template>
    <section class="overflow-hidden rounded-[1.5rem] bg-ink text-white shadow-float">
        <div class="relative px-4 pb-4 pt-4 sm:px-5 sm:pb-5 sm:pt-5">
            <div class="pointer-events-none absolute -right-12 -top-12 h-40 w-40 rounded-full bg-brand-600/30 blur-2xl" />
            <div class="relative flex items-center justify-between gap-3">
                <div class="flex items-center gap-2">
                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-white/10">
                        <AppIcon :name="queue?.status === 'in_service' ? 'bag' : 'clock'" size="sm" />
                    </span>
                    <div>
                        <p class="text-[0.625rem] font-bold uppercase tracking-[0.16em] text-white/55">Antrean saat ini</p>
                        <p class="text-sm font-semibold text-white">{{ currentLabel }}</p>
                    </div>
                </div>
                <span v-if="queue" class="rounded-full px-2.5 py-1 text-[0.6875rem] font-bold ring-1 ring-inset" :class="queueStatusClass(queue.status)">
                    {{ queueStatusLabel(queue.status) }}
                </span>
            </div>

            <div v-if="queue" class="relative mt-5">
                <div class="flex items-end justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-[3.5rem] font-black leading-none tracking-[-0.05em] sm:text-6xl">{{ queue.formatted_number }}</p>
                        <p class="mt-2 truncate text-base font-bold text-white">{{ queue.customer_name || 'Pelanggan tanpa nama' }}</p>
                        <p class="mt-1 text-xs text-white/55">{{ queue.has_order ? 'Pesanan tersedia' : 'Tanpa pesanan' }} · {{ formatTime(queue.created_at) }}</p>
                    </div>
                    <button
                        type="button"
                        class="flex shrink-0 items-center gap-1.5 rounded-2xl bg-white/10 px-3 py-2 text-xs font-bold text-white transition-colors hover:bg-white/15"
                        @click="$emit('open-detail', queue)"
                    >
                        Detail
                        <AppIcon name="chevron-right" size="xs" />
                    </button>
                </div>

                <div v-if="queue.order" class="mt-3">
                    <button
                        type="button"
                        class="flex w-full items-center justify-between rounded-xl border border-white/15 bg-white/10 px-3.5 py-2.5 text-xs font-bold text-white transition-colors hover:bg-white/15"
                        @click="showOrder = !showOrder"
                    >
                        <span class="flex items-center gap-2">
                            <AppIcon name="bag" size="xs" />
                            <span>{{ showOrder ? 'Sembunyikan Pesanan' : 'Lihat Pesanan' }}</span>
                            <span class="rounded-full bg-white/20 px-2 py-0.5 text-[0.6875rem] font-extrabold">{{ queue.order.total_items }} item</span>
                        </span>
                        <span class="flex items-center gap-1.5 font-black text-brand-100">
                            {{ formatCurrency(queue.order.total_price) }}
                            <AppIcon :name="showOrder ? 'chevron-up' : 'chevron-down'" size="xs" />
                        </span>
                    </button>

                    <div v-if="showOrder" class="mt-2 space-y-2 rounded-xl bg-white/10 p-3 text-xs text-white">
                        <ul v-if="queue.order.items?.length" class="divide-y divide-white/10">
                            <li v-for="item in queue.order.items" :key="item.id" class="flex items-start justify-between gap-3 py-2 first:pt-0 last:pb-0">
                                <div class="min-w-0">
                                    <p class="font-bold text-white">{{ item.product_name }}</p>
                                    <p class="mt-0.5 text-[0.6875rem] text-white/70">{{ item.quantity }} × {{ formatCurrency(item.unit_price) }}</p>
                                    <p v-if="item.notes" class="mt-0.5 text-[0.6875rem] italic text-warning-200">Catatan: {{ item.notes }}</p>
                                </div>
                                <span class="shrink-0 font-extrabold text-white">{{ formatCurrency(item.subtotal) }}</span>
                            </li>
                        </ul>
                        <p v-else class="text-white/60">Rincian menu sedang dimuat...</p>

                        <p v-if="queue.order.notes" class="rounded-lg bg-white/5 p-2 text-[0.6875rem] leading-4 text-white/80">
                            <span class="font-bold text-white">Catatan:</span> {{ queue.order.notes }}
                        </p>
                    </div>
                </div>
            </div>

            <div v-else class="relative mt-5 flex items-start gap-3">
                <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-white/10 text-white/70">
                    <AppIcon name="users" size="lg" />
                </span>
                <div>
                    <p class="text-lg font-bold leading-6">Belum ada yang dipanggil</p>
                    <p class="mt-1 text-sm leading-5 text-white/55">Panggil antrean berikutnya untuk mulai melayani pelanggan.</p>
                </div>
            </div>

            <div v-if="queue && actions.length" class="relative mt-5 grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
                <button
                    v-for="action in actions"
                    :key="action.key"
                    type="button"
                    class="rounded-xl px-3 py-3 text-xs font-extrabold uppercase tracking-wide disabled:cursor-not-allowed"
                    :class="darkActionClass(action.tone)"
                    :disabled="busy"
                    :aria-busy="isPending(action.key)"
                    @click="$emit('action', queue, action.key)"
                >
                    {{ isPending(action.key) ? 'Memproses...' : action.label }}
                </button>
                <a
                    v-if="whatsAppLink"
                    :href="whatsAppLink"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="flex items-center justify-center gap-1.5 rounded-xl border border-success-400 bg-success-600 px-3 py-3 text-xs font-extrabold uppercase tracking-wide text-white transition-colors hover:bg-success-700"
                >
                    <AppIcon name="message" size="xs" />
                    Hubungi
                </a>
            </div>

            <button
                type="button"
                class="relative mt-3 flex w-full items-center justify-center gap-2 rounded-xl bg-white px-4 py-3 text-sm font-extrabold text-ink transition hover:bg-stone-100 disabled:cursor-not-allowed disabled:opacity-45"
                :disabled="busy || !sessionActive"
                :aria-busy="nextPending"
                @click="$emit('call-next')"
            >
                <span v-if="nextPending" class="h-4 w-4 animate-spin rounded-full border-2 border-ink/20 border-t-ink" />
                <AppIcon v-else name="arrow-right" size="sm" :stroke-width="2.2" />
                {{ nextPending ? 'Memanggil...' : sessionActive ? 'Panggil antrean berikutnya' : 'Buka sesi untuk memanggil' }}
            </button>
        </div>
    </section>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import AppIcon from './AppIcon.vue';
import { formatCurrency, queueActionClass, queueActions, queueStatusClass, queueStatusLabel } from '../queueDisplay';
import { normalizeWhatsAppNumber, whatsappUrl } from '../whatsapp';

const props = defineProps({
    queue: { type: Object, default: null },
    storeName: { type: String, default: '' },
    busy: { type: Boolean, default: false },
    pendingAction: { type: Object, default: null },
    sessionActive: { type: Boolean, default: false },
});

defineEmits(['action', 'call-next', 'open-detail']);

const showOrder = ref(false);

watch(() => props.queue?.id, () => {
    showOrder.value = false;
});

const actions = computed(() => queueActions(props.queue?.status));
const whatsAppLink = computed(() => {
    if (!props.queue?.customer_phone || !normalizeWhatsAppNumber(props.queue.customer_phone)) {
        return null;
    }
    const msg = `Halo! Kami dari ${props.storeName || 'toko'}. Nomor antrean Anda adalah ${props.queue.formatted_number ?? ''}. Silakan menuju konter sekarang. Terima kasih.`;
    return whatsappUrl(props.queue.customer_phone, msg);
});
const nextPending = computed(() => props.pendingAction?.key === 'next');
const currentLabel = computed(() => {
    if (!props.queue) return 'Siap memanggil';
    return props.queue.status === 'in_service' ? 'Sedang dilayani' : 'Sudah dipanggil';
});

function isPending(key) {
    return props.pendingAction?.key === key && props.pendingAction?.queueId === props.queue?.id;
}

function darkActionClass(tone) {
    return {
        primary: 'bg-success-600 text-white hover:bg-success-700 disabled:opacity-50',
        danger: 'bg-rose-600 text-white hover:bg-rose-700 disabled:opacity-50',
        neutral: 'border border-white/20 text-white hover:bg-white/10 disabled:opacity-50',
    }[tone] ?? queueActionClass(tone);
}

function formatTime(value) {
    return value ? new Date(value).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) : '—';
}
</script>
