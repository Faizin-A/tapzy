<template>
    <AppShell :store-name="storeName">
        <div class="border-b-2 border-stone-200 px-4 py-3">
            <h2 class="text-sm font-extrabold uppercase tracking-wide text-ink">KONFIRMASI PESANAN</h2>
        </div>

        <section
            v-if="isEmpty"
            class="px-4 py-8 text-center"
        >
            <p class="text-sm font-bold text-ink">Keranjang masih kosong</p>
            <p class="mt-2 text-sm leading-6 text-muted">
                Pilih menu terlebih dahulu sebelum membuat pesanan.
            </p>
            <RouterLink
                :to="{ name: 'menu', params: { token: storeToken } }"
                class="mt-4 inline-flex min-h-[44px] items-center justify-center rounded-lg bg-info-600 px-5 text-sm font-extrabold text-white"
            >Lihat menu</RouterLink>
        </section>

        <template v-else>
            <div class="px-4 py-4">
                <div class="flex items-center gap-3">
                    <span class="flex h-10 min-w-[40px] items-center justify-center rounded-lg bg-info-600 text-sm font-extrabold text-white">{{ queueLabel }}</span>
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-ink">{{ customerName || '-' }}</p>
                        <p class="text-xs text-muted">{{ customerPhone || '-' }}</p>
                    </div>
                </div>
            </div>

            <div class="border-t-2 border-stone-200 px-4 py-4">
                <h3 class="text-xs font-extrabold uppercase tracking-wide text-muted">LIST PESANAN</h3>
                <div
                    v-for="item in items"
                    :key="item.product_id"
                    class="mt-3 border-b border-stone-100 pb-3"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-sm font-bold text-ink">{{ item.name }}</p>
                            <p class="mt-0.5 text-xs text-muted">{{ item.quantity }} x {{ formatRupiah(item.price) }}</p>
                            <p v-if="item.notes" class="mt-1 text-xs font-bold text-warning-700">{{ item.notes }}</p>
                        </div>
                        <span class="shrink-0 text-sm font-bold text-ink">{{ formatCents(toCents(item.price) * item.quantity) }}</span>
                    </div>
                </div>

                <div v-if="orderNotes" class="mt-3 bg-stone-50 px-3 py-2">
                    <p class="text-[10px] font-bold uppercase text-muted">Catatan pesanan</p>
                    <p class="mt-1 whitespace-pre-line text-xs leading-5 text-ink">{{ orderNotes }}</p>
                </div>

                <div class="mt-4 flex items-center justify-between border-t-2 border-ink pt-3">
                    <span class="text-sm font-extrabold uppercase text-ink">TOTAL</span>
                    <span class="text-lg font-extrabold text-ink">{{ subtotalLabel }}</span>
                </div>
                <p class="mt-1 text-[10px] text-muted">Total akhir dihitung oleh sistem toko. Pembayaran langsung di toko.</p>
            </div>

            <p
                v-if="submitError"
                class="mx-4 mt-3 bg-rose-50 px-4 py-3 text-sm leading-6 text-rose-800"
                role="alert"
            >
                {{ submitError }}
                <RouterLink
                    v-if="errorCode === 'ORDER_ALREADY_EXISTS'"
                    :to="{ name: 'order-success', params: { accessToken } }"
                    class="font-bold underline underline-offset-2"
                >Lihat status</RouterLink>
                <RouterLink
                    v-else-if="errorCode === 'PRODUCT_NOT_AVAILABLE'"
                    :to="{ name: 'menu', params: { token: storeToken } }"
                    class="font-bold underline underline-offset-2"
                >Perbarui menu</RouterLink>
                <RouterLink
                    v-else
                    :to="{ name: 'store', params: { token: storeToken } }"
                    class="font-bold underline underline-offset-2"
                >Kembali ke toko</RouterLink>
            </p>

            <div class="mt-auto px-4 py-4">
                <button
                    type="button"
                    class="min-h-[52px] w-full rounded-lg bg-success-600 text-base font-extrabold uppercase text-white transition-colors active:bg-success-700 focus-visible:ring-2 focus-visible:ring-success-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:bg-stone-300 disabled:text-stone-600"
                    :disabled="isSubmitting || isEmpty"
                    @click="submitOrder"
                >{{ isSubmitting ? 'MENGIRIM PESANAN...' : 'PESAN & ANTRI' }}</button>
                <RouterLink
                    :to="{ name: 'cart', params: { token: storeToken } }"
                    class="mt-2 flex min-h-[44px] w-full items-center justify-center rounded-lg border-2 border-stone-300 text-sm font-bold text-ink transition-colors active:bg-stone-100"
                >UBAH PESANAN</RouterLink>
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
