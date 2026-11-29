<template>
    <AppShell :store-name="storeName">
        <div class="bg-info-600 px-4 py-3 text-center text-white">
            <p class="text-xs font-bold uppercase tracking-[0.15em]">NOMOR ANTRIAN KAMU</p>
            <p class="mt-1 text-2xl font-extrabold tracking-tight">{{ queueLabel }}</p>
        </div>

        <div class="flex items-center justify-between border-b-2 border-stone-200 px-4 py-3">
            <h2 class="text-sm font-extrabold uppercase tracking-wide text-ink">LIST PESANAN</h2>
            <RouterLink
                :to="{ name: 'menu', params: { token: storeToken } }"
                class="text-xs font-bold text-info-600 active:text-info-800"
            >TAMBAH MENU</RouterLink>
        </div>

        <section
            v-if="isEmpty"
            class="px-4 py-8 text-center"
        >
            <p class="text-sm font-bold text-ink">Belum ada item dipilih</p>
            <p class="mt-2 text-sm leading-6 text-muted">
                Pilih menu terlebih dahulu sebelum melanjutkan.
            </p>
            <RouterLink
                :to="{ name: 'menu', params: { token: storeToken } }"
                class="mt-4 inline-flex min-h-[44px] items-center justify-center rounded-lg bg-info-600 px-5 text-sm font-extrabold text-white"
            >Lihat menu</RouterLink>
        </section>

        <template v-else>
            <div class="flex-1 px-4 py-3">
                <p
                    v-if="cartMessage"
                    class="mb-3 bg-warning-50 px-3 py-2 text-xs leading-5 text-warning-700"
                    role="status"
                >{{ cartMessage }}</p>

                <div
                    v-for="item in items"
                    :key="item.product_id"
                    class="border-b border-stone-200 py-4"
                >
                    <div class="flex items-center justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <div class="flex items-start justify-between gap-2">
                                <p class="text-sm font-bold text-ink">{{ item.name }}</p>
                                <button
                                    type="button"
                                    class="shrink-0 text-xs font-bold text-rose-600 active:text-rose-800"
                                    @click="removeItem(item.product_id)"
                                >Hapus</button>
                            </div>
                            <p class="mt-0.5 text-sm text-muted">{{ formatRupiah(item.price) }} x {{ item.quantity }}</p>
                            <p class="mt-0.5 text-sm font-bold text-ink">{{ formatCents(toCents(item.price) * item.quantity) }}</p>
                        </div>
                        <QuantityStepper
                            :quantity="item.quantity"
                            @decrease="decrement(item.product_id)"
                            @increase="increment(item.product_id)"
                        />
                    </div>
                    <input
                        :value="item.notes"
                        type="text"
                        maxlength="255"
                        placeholder="Tambahkan catatan..."
                        class="mt-2 block min-h-[40px] w-full rounded-lg border border-stone-300 bg-white px-3 text-xs text-ink outline-none placeholder:text-stone-400 focus:border-info-600"
                        @input="setItemNotes(item.product_id, $event.target.value)"
                    >
                </div>

                <div class="mt-4 border-b border-stone-200 pb-4">
                    <label class="block">
                        <span class="text-xs font-extrabold uppercase tracking-wide text-muted">CATATAN PESANAN</span>
                        <textarea
                            :value="orderNotes"
                            rows="2"
                            maxlength="1000"
                            placeholder="Contoh: pesanan dibungkus terpisah"
                            class="mt-2 w-full resize-y rounded-lg border border-stone-300 bg-white px-3 py-2 text-xs text-ink outline-none placeholder:text-stone-400 focus:border-info-600"
                            @input="setOrderNotes($event.target.value)"
                        ></textarea>
                    </label>
                </div>

                <div class="mt-4 flex items-center justify-between border-t-2 border-ink pt-3">
                    <div>
                        <span class="text-xs font-extrabold uppercase text-muted">TOTAL ({{ itemCount }} item)</span>
                    </div>
                    <span class="text-lg font-extrabold text-ink">{{ subtotalLabel }}</span>
                </div>
                <p class="mt-1 text-[10px] text-muted">Total akhir dihitung oleh sistem toko saat pesanan dibuat.</p>
            </div>

            <div class="mt-auto px-4 pb-5">
                <RouterLink
                    :to="{ name: 'confirm', params: { token: storeToken } }"
                    class="flex min-h-[52px] w-full items-center justify-center rounded-lg bg-success-600 text-base font-extrabold uppercase text-white transition-colors active:bg-success-700 focus-visible:ring-2 focus-visible:ring-success-600 focus-visible:ring-offset-2"
                >PESAN &amp; ANTRI</RouterLink>
            </div>
        </template>
    </AppShell>
</template>

<script setup>
import { computed, onMounted } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import AppShell from '../components/AppShell.vue';
import QuantityStepper from '../components/QuantityStepper.vue';
import { useCart } from '../composables/useCart';
import { formatCents, formatRupiah, toCents } from '../format';
import { getQueueContext } from '../storage';

const route = useRoute();
const storeToken = computed(() => String(route.params.token ?? ''));
const queueContext = getQueueContext();
const accessToken = computed(() => String(queueContext?.access_token ?? ''));

const {
    items,
    orderNotes,
    itemCount,
    subtotalLabel,
    isEmpty,
    message: cartMessage,
    increment,
    decrement,
    removeItem,
    setItemNotes,
    setOrderNotes,
} = useCart(accessToken);

const storeName = computed(() => queueContext?.store_name ?? 'Toko');
const queueLabel = computed(() => queueContext?.formatted_number ?? '—');

onMounted(() => {
    document.title = `Keranjang ${storeName.value} - TAPZY`;
});
</script>
