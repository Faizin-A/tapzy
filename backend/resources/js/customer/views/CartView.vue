<template>
    <AppShell :store-name="storeName" sticky-header>
        <template #subheader>
            <div class="bg-info-600 px-4 py-2.5 text-white sm:px-6">
                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                    <span class="text-[11px] font-semibold uppercase tracking-wide text-info-100">Nomor Antrian</span>
                    <span class="rounded-lg bg-white/15 px-2.5 py-0.5 text-base font-extrabold tabular-nums tracking-tight text-white">{{ queueLabel }}</span>
                    </div>
                    <span class="rounded-full bg-white/15 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide text-white">2. Catatan Pesanan</span>
                </div>
            </div>
        </template>

        <section
            v-if="isEmpty"
            class="mx-4 my-6 rounded-3xl border border-line bg-white px-5 py-10 text-center shadow-card sm:mx-6"
        >
            <p class="text-base font-extrabold text-ink">Belum ada menu dipilih</p>
            <p class="mt-2 text-sm leading-6 text-muted">
                Pilih menu terlebih dahulu sebelum menambahkan catatan dan mengirim pesanan.
            </p>
            <RouterLink
                :to="{ name: 'menu', params: { token: storeToken } }"
                class="mt-5 inline-flex min-h-[48px] items-center justify-center rounded-xl bg-brand-600 px-5 text-sm font-extrabold text-white shadow-sm"
            >Lihat daftar menu</RouterLink>
        </section>

        <template v-else>
            <div class="flex-1 px-4 py-5 sm:px-6">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-[0.14em] text-brand-700">Review &amp; Catatan</p>
                        <h2 class="mt-0.5 text-xl font-bold tracking-[-0.025em] text-ink">List pesanan Anda</h2>
                    </div>
                    <RouterLink
                        :to="{ name: 'menu', params: { token: storeToken } }"
                        class="inline-flex min-h-[40px] items-center rounded-xl border border-brand-200 bg-brand-50 px-3.5 text-xs font-bold text-brand-700 transition-colors hover:border-brand-300 hover:bg-brand-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2"
                    >+ Tambah menu</RouterLink>
                </div>

                <p
                    v-if="cartMessage"
                    class="mt-3 rounded-xl border border-warning-200 bg-warning-50 px-3.5 py-2.5 text-xs font-semibold leading-5 text-warning-800"
                    role="status"
                >{{ cartMessage }}</p>

                <div class="mt-4 space-y-3">
                    <div
                        v-for="item in items"
                        :key="item.product_id"
                        class="rounded-xl border border-line/90 bg-white p-4 shadow-sm"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0 flex-1">
                                <div class="flex items-start justify-between gap-2">
                                        <p class="text-sm font-bold leading-5 text-ink">{{ item.name }}</p>
                                    <button
                                        type="button"
                                        class="shrink-0 rounded-lg px-2 py-1 text-xs font-bold text-rose-600 transition-colors hover:bg-rose-50 active:text-rose-800"
                                        @click="removeItem(item.product_id)"
                                    >Hapus</button>
                                </div>
                                <p class="mt-0.5 text-xs text-muted">{{ formatRupiah(item.price) }} × {{ item.quantity }}</p>
                                <p class="mt-1 text-sm font-black text-brand-700">{{ formatCents(toCents(item.price) * item.quantity) }}</p>
                            </div>
                            <QuantityStepper
                                :quantity="item.quantity"
                                :min="0"
                                @decrease="decrement(item.product_id)"
                                @increase="increment(item.product_id)"
                            />
                        </div>
                        <label class="mt-3 block">
                            <span class="text-[11px] font-bold uppercase tracking-wide text-muted">Catatan menu (opsional)</span>
                            <input
                                :value="item.notes"
                                type="text"
                                maxlength="255"
                                placeholder="Mis. tidak pedas, tanpa bawang..."
                                class="mt-1.5 block min-h-[44px] w-full rounded-xl border border-line bg-canvas px-3.5 text-sm font-medium text-ink outline-none transition-colors placeholder:text-stone-400 focus:border-brand-600 focus:bg-white focus:ring-2 focus:ring-brand-100"
                                @input="setItemNotes(item.product_id, $event.target.value)"
                            >
                        </label>
                    </div>
                </div>

                <div class="mt-4 rounded-xl border border-line/90 bg-white p-4 shadow-sm">
                    <label class="block">
                        <span class="text-xs font-extrabold uppercase tracking-wide text-muted">Catatan pesanan keseluruhan (opsional)</span>
                        <textarea
                            :value="orderNotes"
                            rows="3"
                            maxlength="1000"
                            placeholder="Contoh: pesanan dibungkus terpisah, sambal dipisah..."
                            class="mt-2 w-full resize-y rounded-xl border border-line bg-canvas px-3.5 py-2.5 text-sm font-medium text-ink outline-none transition-colors placeholder:text-stone-400 focus:border-brand-600 focus:bg-white focus:ring-2 focus:ring-brand-100"
                            @input="setOrderNotes($event.target.value)"
                        ></textarea>
                    </label>
                </div>

                <div class="mt-4 rounded-xl border border-line/90 bg-white p-4 shadow-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wide text-muted">Total sementara ({{ itemCount }} item)</span>
                        <span class="text-lg font-extrabold tabular-nums text-ink">{{ subtotalLabel }}</span>
                    </div>
                    <p class="mt-1.5 text-xs text-muted">Total akhir dihitung oleh sistem toko saat pesanan dibuat.</p>
                </div>
            </div>
        </template>

        <template v-if="!isEmpty" #bottom>
            <div class="flex items-center justify-between gap-3 px-4 py-3 sm:px-6">
                <RouterLink
                    :to="{ name: 'menu', params: { token: storeToken } }"
                    class="inline-flex min-h-[48px] shrink-0 items-center justify-center rounded-xl border border-line bg-white px-4 text-xs font-bold uppercase text-ink transition-colors hover:bg-stone-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2"
                >Kembali</RouterLink>
                <RouterLink
                    :to="{ name: 'confirm', params: { token: storeToken } }"
                    class="inline-flex min-h-[48px] flex-1 items-center justify-center rounded-xl bg-success-600 px-5 text-sm font-bold uppercase tracking-wide text-white shadow-sm transition-colors hover:bg-success-700 hover:shadow-md active:bg-success-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-success-600 focus-visible:ring-offset-2"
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
    document.title = `Catatan Pesanan ${storeName.value} - TAPZY`;
});
</script>
