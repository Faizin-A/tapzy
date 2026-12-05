<template>
    <section class="overflow-hidden rounded-2xl bg-ink text-white">
        <div class="px-4 pb-4 pt-4 sm:px-6 sm:pb-6 sm:pt-5">
            <div class="relative flex items-center justify-between gap-3">
                <div class="flex items-center gap-2">
                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-white/10">
                        <AppIcon :name="queue?.status === 'in_service' ? 'bag' : 'clock'" size="sm" />
                    </span>
                    <div>
                        <p class="text-xs text-stone-300">Antrean saat ini</p>
                        <p class="text-sm font-medium text-white">{{ currentLabel }}</p>
                    </div>
                </div>
                <span v-if="queue" class="rounded-md px-2.5 py-1 text-xs font-medium" :class="queueStatusClass(queue.status)">
                    {{ queueStatusLabel(queue.status) }}
                </span>
            </div>

            <div v-if="queue" class="relative mt-5">
                <div class="flex items-end justify-between gap-4">
                    <div class="min-w-0">
                        <p class="flex items-center gap-3 font-mono text-5xl font-medium leading-none tabular-nums text-brand-100 sm:text-6xl">
                            <span class="h-10 w-1.5 shrink-0 rounded-full bg-brand-500" aria-hidden="true" />
                            {{ queue.formatted_number }}
                        </p>
                        <p class="mt-2 truncate text-base font-medium text-white">{{ queue.customer_name || 'Pelanggan tanpa nama' }}</p>
                        <p class="mt-1 text-sm text-stone-300">{{ queue.has_order ? 'Pesanan tersedia' : 'Tanpa pesanan' }} · {{ formatTime(queue.created_at) }}</p>
                    </div>
                    <button
                        type="button"
                        class="flex shrink-0 items-center gap-1.5 rounded-lg bg-white/10 px-3 py-2 text-sm font-medium text-white transition-colors hover:bg-white/15"
                        @click="$emit('open-detail', queue)"
                    >
                        Detail
                        <AppIcon name="chevron-right" size="xs" />
                    </button>
                </div>

                <div v-if="queue.order" class="mt-3">
                    <button
                        type="button"
                        class="flex w-full items-center justify-between rounded-lg border border-white/15 bg-white/10 px-3.5 py-2.5 text-sm font-medium text-white transition-colors hover:bg-white/15"
                        @click="showOrder = !showOrder"
                    >
                        <span class="flex items-center gap-2">
                            <AppIcon name="bag" size="xs" />
                            <span>{{ showOrder ? 'Sembunyikan pesanan' : 'Lihat pesanan' }}</span>
                            <span class="font-mono text-xs tabular-nums text-stone-300">{{ queue.order.total_items }} item</span>
                        </span>
                        <span class="flex items-center gap-1.5 font-mono font-medium tabular-nums text-white">
                            {{ formatCurrency(queue.order.total_price) }}
                            <AppIcon :name="showOrder ? 'chevron-up' : 'chevron-down'" size="xs" />
                        </span>
                    </button>

                    <div v-if="showOrder" class="mt-2 space-y-2 rounded-lg bg-white/10 p-3 text-sm text-white">
                        <ul v-if="queue.order.items?.length" class="divide-y divide-white/10">
                            <li v-for="item in queue.order.items" :key="item.id" class="flex items-start justify-between gap-3 py-2 first:pt-0 last:pb-0">
                                <div class="min-w-0">
                                    <p class="font-medium text-white">{{ item.product_name }}</p>
                                    <p class="mt-0.5 text-xs text-stone-300">{{ item.quantity }} × {{ formatCurrency(item.unit_price) }}</p>
                                    <p v-if="item.notes" class="mt-0.5 text-xs text-stone-300">Catatan: {{ item.notes }}</p>
                                </div>
                                <span class="shrink-0 font-medium text-white">{{ formatCurrency(item.subtotal) }}</span>
                            </li>
                        </ul>
                        <p v-else class="text-stone-300">Rincian menu sedang dimuat...</p>

                        <p v-if="queue.order.notes" class="rounded-lg bg-white/5 p-2 text-xs leading-4 text-stone-200">
                            <span class="font-medium text-white">Catatan:</span> {{ queue.order.notes }}
                        </p>
                    </div>
                </div>
            </div>

            <div v-else class="relative mt-5 flex items-start gap-3">
                <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-white/10 text-stone-300">
                    <AppIcon name="users" size="lg" />
                </span>
                <div>
                    <p class="text-lg font-medium leading-6">Belum ada yang dipanggil</p>
                    <p class="mt-1 text-sm leading-5 text-stone-300">Panggil antrean berikutnya untuk mulai melayani pelanggan.</p>
                </div>
            </div>

            <div v-if="queue && (actions.length || (['called', 'in_service'].includes(queue.status) && audioSupported))" class="relative mt-5 grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
                <button
                    v-for="action in actions"
                    :key="action.key"
                    type="button"
                    class="rounded-lg px-3 py-3 text-sm font-medium disabled:cursor-not-allowed"
                    :class="darkActionClass(action.tone)"
                    :disabled="busy || (queue.order?.payment_status === 'unpaid' && ['call', 'start', 'complete'].includes(action.key))"
                    :aria-busy="isPending(action.key)"
                    @click="$emit('action', queue, action.key)"
                >
                    {{ isPending(action.key) ? 'Memproses...' : action.label }}
                </button>
                <button
                    v-if="['called', 'in_service'].includes(queue.status) && audioSupported"
                    type="button"
                    class="flex items-center justify-center gap-1.5 rounded-lg border border-brand-400 bg-brand-600 px-3 py-3 text-sm font-medium text-white transition-colors hover:bg-brand-700 disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="busy || announcing"
                    :aria-busy="announcing"
                    @click="$emit('replay-voice', queue)"
                >
                    <AppIcon name="volume-on" size="xs" />
                    {{ announcing ? 'Memanggil suara...' : 'Panggil lagi' }}
                </button>
                <button
                    v-if="queue.order"
                    type="button"
                    class="flex items-center justify-center gap-1.5 rounded-lg px-3 py-3 text-sm font-extrabold transition-colors disabled:cursor-not-allowed disabled:opacity-50"
                    :class="queue.order.payment_status === 'paid' ? 'border border-warning-300 bg-warning-50 text-warning-800 hover:bg-warning-100' : 'border border-success-300 bg-success-600 text-white hover:bg-success-700'"
                    :disabled="busy"
                    @click="$emit('update-payment', queue, queue.order.payment_status === 'paid' ? 'unpaid' : 'paid')"
                >
                    {{ queue.order.payment_status === 'paid' ? 'Ubah ke BELUM BAYAR' : 'Tandai SUDAH BAYAR' }}
                </button>
                <a
                    v-if="whatsAppLink"
                    :href="whatsAppLink"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="flex items-center justify-center gap-1.5 rounded-lg border border-success-400 bg-success-600 px-3 py-3 text-sm font-medium text-white transition-colors hover:bg-success-700"
                >
                    <AppIcon name="message" size="xs" />
                    Hubungi
                </a>
            </div>
            <p v-if="queue?.order?.payment_status === 'unpaid'" class="mt-2 rounded-lg bg-warning-500/15 px-3 py-2 text-xs font-semibold text-warning-100" role="status">
                Pesanan belum dibayar. Pembayaran diperlukan sebelum antrean dapat dipanggil atau dilayani.
            </p>

            <div v-if="audioSupported" class="relative mt-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-white/10 bg-white/5 px-3 py-2">
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-medium transition-colors"
                    :class="soundEnabled ? 'bg-success-500/20 text-success-200 hover:bg-success-500/30' : 'bg-white/10 text-stone-300 hover:bg-white/15'"
                    :aria-pressed="soundEnabled"
                    @click="$emit('toggle-sound')"
                >
                    <AppIcon :name="soundEnabled ? 'volume-on' : 'volume-off'" size="xs" />
                    {{ soundEnabled ? 'Suara panggilan aktif' : 'Suara panggilan bisu' }}
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-white/15 px-2.5 py-1.5 text-xs font-medium text-stone-200 transition-colors hover:bg-white/10 disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="announcing"
                    :aria-busy="announcing"
                    @click="$emit('test-sound')"
                >
                    {{ announcing ? 'Memutar tes...' : 'Tes speaker' }}
                </button>
            </div>

            <button
                type="button"
                class="relative mt-3 flex w-full items-center justify-center gap-2 rounded-lg bg-white px-4 py-3 text-sm font-medium text-ink transition-colors hover:bg-stone-100 disabled:cursor-not-allowed disabled:opacity-45"
                :disabled="busy || !sessionActive"
                :aria-busy="nextPending"
                @click="$emit('call-next')"
            >
                <span v-if="nextPending" class="h-4 w-4 animate-spin rounded-full border-2 border-ink/20 border-t-ink" />
                <AppIcon v-else name="arrow-right" size="sm" :stroke-width="2.2" />
                {{ nextPending ? 'Memanggil...' : sessionActive ? 'Panggil antrean berikutnya' : 'Buka sesi untuk memanggil' }}
            </button>
            <p v-if="queue?.order?.payment_status === 'unpaid'" class="relative mt-2 rounded-lg bg-warning-500/15 px-3 py-2 text-xs font-semibold text-warning-100" role="status">
                Pesanan belum dibayar. Tandai lunas sebelum memanggil atau melayani antrean.
            </p>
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
    soundEnabled: { type: Boolean, default: true },
    audioSupported: { type: Boolean, default: true },
    announcing: { type: Boolean, default: false },
});

defineEmits(['action', 'call-next', 'open-detail', 'toggle-sound', 'test-sound', 'replay-voice', 'update-payment']);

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
