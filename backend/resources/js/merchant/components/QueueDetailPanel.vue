<template>
    <div class="space-y-3">
        <section class="merchant-card p-4 sm:p-5">
            <div class="flex items-start justify-between gap-4">
                <div class="min-w-0">
                    <p class="merchant-eyebrow">Nomor antrean</p>
                    <p class="mt-1 text-4xl font-black tracking-[-0.04em] text-ink">{{ queue.formatted_number }}</p>
                    <p class="mt-1.5 truncate text-base font-bold text-ink">{{ queue.customer_name || 'Pelanggan tanpa nama' }}</p>
                    <div class="mt-2 flex flex-wrap items-center gap-2">
                        <span class="inline-flex rounded-full px-2.5 py-1 text-[0.6875rem] font-bold ring-1 ring-inset" :class="queueStatusClass(queue.status)">
                            {{ queueStatusLabel(queue.status) }}
                        </span>
                        <span class="text-xs text-muted">{{ formatDate(queue.created_at) }}</span>
                    </div>
                </div>
                <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-brand-50 text-brand-600">
                    <AppIcon name="receipt" size="lg" />
                </span>
            </div>

            <dl v-if="queue.queue_notes" class="mt-4 rounded-2xl bg-canvas p-3.5 text-sm">
                <dt class="text-[0.6875rem] font-bold uppercase tracking-wide text-muted">Catatan antrean</dt>
                <dd class="mt-1 whitespace-pre-line leading-6 text-stone-700">{{ queue.queue_notes }}</dd>
            </dl>
        </section>

        <section class="merchant-card p-4 sm:p-5">
            <div class="flex items-center gap-2">
                <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-success-50 text-success-700">
                    <AppIcon name="message" size="sm" />
                </span>
                <div>
                    <h3 class="text-sm font-bold text-ink">Hubungi pelanggan</h3>
                    <p class="text-xs text-muted">Pesan dapat diedit sebelum dikirim.</p>
                </div>
            </div>

            <template v-if="whatsAppAvailable">
                <label class="merchant-label mt-4" :for="`whatsapp-message-${queue.id}`">Pesan WhatsApp</label>
                <textarea
                    :id="`whatsapp-message-${queue.id}`"
                    v-model="whatsAppMessage"
                    class="merchant-input min-h-24 resize-y"
                    maxlength="1000"
                />
                <a
                    v-if="whatsAppLink"
                    :href="whatsAppLink"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="mt-2 flex w-full items-center justify-center gap-2 rounded-xl bg-success-600 px-4 py-3 text-sm font-bold text-white hover:bg-success-700"
                >
                    <AppIcon name="message" size="sm" />
                    Buka WhatsApp
                </a>
                <p class="mt-2 text-[0.6875rem] leading-5 text-muted">Pesan tidak dikirim otomatis. Tinjau dan tekan tombol kirim di WhatsApp.</p>
            </template>
            <p v-else class="mt-3 rounded-2xl bg-canvas p-3 text-sm text-muted">Nomor WhatsApp pelanggan tidak tersedia.</p>
        </section>

        <section v-if="queue.order" class="merchant-card p-4 sm:p-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-info-50 text-info-600">
                        <AppIcon name="bag" size="sm" />
                    </span>
                    <div>
                        <h3 class="text-sm font-bold text-ink">Pesanan</h3>
                        <p class="text-xs text-muted">{{ queue.order.order_code }}</p>
                    </div>
                </div>
                <span class="rounded-full bg-canvas px-2.5 py-1 text-[0.6875rem] font-bold text-muted">{{ queue.order.total_items }} item</span>
            </div>

            <ul v-if="items.length" class="mt-3 divide-y divide-line">
                <li v-for="item in items" :key="item.id" class="flex items-start justify-between gap-4 py-3">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-ink">{{ item.product_name }}</p>
                        <p class="mt-0.5 text-xs text-muted">{{ item.quantity }} × {{ formatCurrency(item.unit_price) }}</p>
                        <p v-if="item.notes" class="mt-1 rounded-lg bg-warning-50 px-2 py-1 text-xs italic text-warning-800">Catatan: {{ item.notes }}</p>
                    </div>
                    <p class="shrink-0 text-sm font-bold text-ink">{{ formatCurrency(item.subtotal) }}</p>
                </li>
            </ul>

            <p v-if="queue.order.notes" class="mt-2 rounded-xl bg-canvas p-3 text-sm leading-6 text-stone-600">
                <span class="font-semibold text-stone-700">Catatan pesanan:</span> {{ queue.order.notes }}
            </p>

            <div class="mt-3 flex items-center justify-between border-t border-line pt-3">
                <span class="text-sm text-muted">Total</span>
                <span class="text-xl font-extrabold tracking-tight text-ink">{{ formatCurrency(queue.order.total_price) }}</span>
            </div>
            <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                <span class="rounded-full px-3 py-1.5 text-xs font-extrabold" :class="queue.order.payment_status === 'paid' ? 'bg-success-100 text-success-800' : 'bg-warning-100 text-warning-800'">
                    {{ queue.order.payment_status === 'paid' ? 'SUDAH BAYAR' : 'BELUM BAYAR' }}
                </span>
                <button
                    type="button"
                    class="min-h-[40px] rounded-lg px-3 py-2 text-xs font-extrabold transition-colors disabled:cursor-not-allowed disabled:opacity-50"
                    :class="queue.order.payment_status === 'paid' ? 'border border-warning-300 bg-warning-50 text-warning-800 hover:bg-warning-100' : 'bg-success-600 text-white hover:bg-success-700'"
                    :disabled="paymentUpdating"
                    @click="$emit('update-payment', queue, queue.order.payment_status === 'paid' ? 'unpaid' : 'paid')"
                >
                    {{ paymentUpdating ? 'Menyimpan...' : queue.order.payment_status === 'paid' ? 'Ubah ke BELUM BAYAR' : 'Tandai SUDAH BAYAR' }}
                </button>
            </div>
            <p v-if="queue.order.paid_at" class="mt-1 text-right text-[0.6875rem] text-muted">Ditandai dibayar {{ formatDate(queue.order.paid_at) }}</p>
            <p v-else class="mt-1 text-right text-[0.6875rem] text-muted">Pembayaran dilakukan langsung di kasir toko.</p>
        </section>
    </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import AppIcon from './AppIcon.vue';
import { formatCurrency, queueStatusClass, queueStatusLabel } from '../queueDisplay';
import { normalizeWhatsAppNumber, whatsappUrl } from '../whatsapp';

const props = defineProps({
    queue: { type: Object, required: true },
    storeName: { type: String, default: '' },
    paymentUpdating: { type: Boolean, default: false },
});

defineEmits(['update-payment']);

const whatsAppMessage = ref('');
const items = computed(() => props.queue.order?.items ?? []);
const whatsAppAvailable = computed(() => Boolean(normalizeWhatsAppNumber(props.queue.customer_phone)));
const whatsAppLink = computed(() => whatsappUrl(props.queue.customer_phone, whatsAppMessage.value));

watch(
    () => [props.queue?.id, props.storeName],
    () => {
        whatsAppMessage.value = `Halo! Kami dari ${props.storeName || 'toko kami'}. Nomor antrean Anda adalah ${props.queue?.formatted_number ?? ''}. Silakan hubungi kami jika ada pertanyaan. Terima kasih.`;
    },
    { immediate: true },
);

function formatDate(value) {
    return value ? new Date(value).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) : '—';
}
</script>
