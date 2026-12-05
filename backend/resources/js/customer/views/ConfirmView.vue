<template>
    <AppShell :store-name="storeName" sticky-header>
        <template #subheader>
            <div class="bg-info-600 px-4 py-2.5 text-white sm:px-6">
                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                    <span class="text-[11px] font-semibold uppercase tracking-wide text-info-100">Nomor Antrian</span>
                    <span class="rounded-lg bg-white/15 px-2.5 py-0.5 text-base font-extrabold tabular-nums tracking-tight text-white">{{ queueLabel }}</span>
                    </div>
                    <span class="rounded-full bg-white/15 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide text-white">3. Konfirmasi</span>
                </div>
            </div>
        </template>

        <section
            v-if="isEmpty"
            class="mx-4 my-6 rounded-3xl border border-line bg-white px-5 py-10 text-center shadow-card sm:mx-6"
        >
            <p class="text-base font-extrabold text-ink">Keranjang masih kosong</p>
            <p class="mt-2 text-sm leading-6 text-muted">
                Pilih menu terlebih dahulu sebelum membuat pesanan.
            </p>
            <RouterLink
                :to="{ name: 'menu', params: { token: storeToken } }"
                class="mt-5 inline-flex min-h-[48px] items-center justify-center rounded-xl bg-brand-600 px-5 text-sm font-extrabold text-white"
            >Lihat menu</RouterLink>
        </section>

        <template v-else>
            <div class="flex-1 space-y-4 px-4 py-5 sm:px-6">
                <div class="rounded-xl border border-line/90 bg-white p-4 shadow-sm">
                    <p class="text-xs font-bold uppercase tracking-[0.14em] text-brand-700">Konfirmasi Pesanan</p>
                    <div class="mt-3 flex items-center gap-3">
                        <span class="flex h-11 min-w-[48px] items-center justify-center rounded-xl bg-info-600 px-2.5 text-sm font-extrabold tabular-nums text-white">{{ queueLabel }}</span>
                        <div class="min-w-0">
                            <p class="text-sm font-bold text-ink">{{ customerName || 'Pelanggan' }}</p>
                            <p class="text-xs text-muted">{{ customerPhone || 'Tanpa nomor WhatsApp' }}</p>
                        </div>
                    </div>
                </div>

                <div class="rounded-xl border border-line/90 bg-white p-4 shadow-sm">
                    <h2 class="text-xs font-semibold uppercase tracking-wide text-muted">Rincian Pesanan ({{ itemCount }} item)</h2>
                    <div class="mt-3 divide-y divide-line">
                        <div
                            v-for="item in items"
                            :key="item.product_id"
                            class="py-3 first:pt-0 last:pb-0"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-bold leading-5 text-ink">{{ item.name }}</p>
                                    <p class="mt-0.5 text-xs text-muted">{{ item.quantity }} × {{ formatRupiah(item.price) }}</p>
                                    <p v-if="item.notes" class="mt-1 rounded-lg bg-warning-50 px-2 py-1 text-xs font-bold text-warning-800">Catatan: {{ item.notes }}</p>
                                </div>
                                <span class="shrink-0 text-sm font-black text-ink">{{ formatCents(toCents(item.price) * item.quantity) }}</span>
                            </div>
                        </div>
                    </div>

                    <div v-if="orderNotes" class="mt-3 rounded-xl border border-line bg-canvas px-3.5 py-2.5">
                        <p class="text-[10px] font-extrabold uppercase tracking-wide text-muted">Catatan pesanan</p>
                        <p class="mt-1 whitespace-pre-line text-xs leading-5 text-ink">{{ orderNotes }}</p>
                    </div>

                    <div class="mt-4 flex items-center justify-between border-t border-line pt-3">
                        <span class="text-sm font-extrabold uppercase text-ink">Total</span>
                        <span class="text-lg font-bold tabular-nums text-brand-700">{{ subtotalLabel }}</span>
                    </div>
                    <p class="mt-1.5 text-xs text-muted">Total akhir dihitung oleh sistem toko. Pembayaran dilakukan langsung di toko.</p>
                </div>

                <p
                    v-if="submitError"
                    class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm leading-6 text-rose-800"
                    role="alert"
                >
                    {{ submitError }}
                    <RouterLink
                        v-if="errorCode === 'ORDER_ALREADY_EXISTS'"
                        :to="{ name: 'order-success', params: { accessToken } }"
                        class="ml-1 font-bold underline underline-offset-2"
                    >Lihat status</RouterLink>
                    <RouterLink
                        v-else-if="errorCode === 'PRODUCT_NOT_AVAILABLE'"
                        :to="{ name: 'menu', params: { token: storeToken } }"
                        class="ml-1 font-bold underline underline-offset-2"
                    >Perbarui menu</RouterLink>
                    <RouterLink
                        v-else
                        :to="{ name: 'store', params: { token: storeToken } }"
                        class="ml-1 font-bold underline underline-offset-2"
                    >Kembali ke toko</RouterLink>
                </p>
            </div>
        </template>

        <template v-if="!isEmpty" #bottom>
            <div class="space-y-2 px-4 py-3 sm:px-6">
                <button
                    type="button"
                    class="min-h-[52px] w-full rounded-xl bg-success-600 text-base font-bold uppercase tracking-wide text-white shadow-sm transition-colors hover:bg-success-700 hover:shadow-md active:bg-success-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-success-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:bg-stone-300 disabled:text-stone-600"
                    :disabled="isSubmitting || isEmpty"
                    @click="submitOrder"
                >{{ isSubmitting ? 'MENGIRIM PESANAN...' : 'PESAN & ANTRI' }}</button>
                <RouterLink
                    :to="{ name: 'cart', params: { token: storeToken } }"
                    class="flex min-h-[44px] w-full items-center justify-center rounded-xl border border-line bg-white text-xs font-bold uppercase text-ink transition-colors hover:bg-stone-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2"
                >Ubah Pesanan &amp; Catatan</RouterLink>
            </div>
        </template>
    </AppShell>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import api, { getOrderErrorMessage } from '../api';
import AppShell from '../components/AppShell.vue';
import { useCart } from '../composables/useCart';
import { formatCents, formatRupiah, toCents } from '../format';
import { getQueueContext, saveOrder } from '../storage';

const route = useRoute();
const router = useRouter();
const storeToken = computed(() => String(route.params.token ?? ''));
const queueContext = getQueueContext();
const accessToken = computed(() => String(queueContext?.access_token ?? ''));

const {
    items,
    orderNotes,
    itemCount,
    subtotalLabel,
    isEmpty,
    toPayload,
    clear,
} = useCart(accessToken);

const storeName = computed(() => queueContext?.store_name ?? 'Toko');
const queueLabel = computed(() => queueContext?.formatted_number ?? '—');
const customerName = computed(() => queueContext?.customer_name ?? null);
const customerPhone = computed(() => queueContext?.customer_phone ?? null);

const isSubmitting = ref(false);
const submitError = ref(null);
const errorCode = ref(null);

async function submitOrder() {
    if (isSubmitting.value || isEmpty.value || !accessToken.value) {
        return;
    }

    isSubmitting.value = true;
    submitError.value = null;
    errorCode.value = null;

    try {
        const response = await api.post(
            `/public/queues/${encodeURIComponent(accessToken.value)}/orders`,
            toPayload(),
        );

        const order = response.data?.data;

        if (!order) {
            submitError.value = 'Pesanan berhasil dikirim, tetapi ringkasan pesanan tidak tersedia. Silakan hubungi petugas.';

            return;
        }

        saveOrder(accessToken.value, {
            order,
            store_token: storeToken.value,
            store_name: storeName.value,
            queue_number: queueLabel.value,
            saved_at: new Date().toISOString(),
        });
        clear();
        await router.replace({
            name: 'order-success',
            params: { accessToken: accessToken.value },
        });
    } catch (requestError) {
        errorCode.value = requestError?.response?.data?.error_code ?? null;
        submitError.value = getOrderErrorMessage(requestError);
    } finally {
        isSubmitting.value = false;
    }
}

onMounted(() => {
    document.title = `Konfirmasi Pesanan ${storeName.value} - TAPZY`;
});
</script>
