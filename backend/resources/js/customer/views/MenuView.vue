<template>
    <AppShell :store-name="storeName">
        <div class="bg-info-600 px-4 py-3 text-center text-white">
            <p class="text-xs font-bold uppercase tracking-[0.15em]">NOMOR ANTRIAN KAMU</p>
            <p class="mt-1 text-2xl font-extrabold tracking-tight">{{ queueLabel }}</p>
        </div>

        <LoadingState v-if="loading" />

        <ErrorState
            v-else-if="error"
            :message="error"
            @retry="load"
        />

        <section
            v-else-if="orderingDisabled"
            class="px-4 py-6 text-center"
        >
            <p class="text-sm font-bold text-warning-800">Pemesanan menu tidak tersedia</p>
            <p class="mt-2 text-sm leading-6 text-warning-700">
                Toko ini hanya menggunakan antrean.
            </p>
            <RouterLink
                :to="{ name: 'store', params: { token: storeToken } }"
                class="mt-4 inline-flex min-h-[44px] items-center justify-center rounded-lg bg-warning-700 px-5 text-sm font-extrabold text-white"
            >Kembali ke toko</RouterLink>
        </section>

        <section
            v-else-if="notFound"
            class="px-4 py-6 text-center"
        >
            <p class="text-sm font-bold text-ink">Menu tidak ditemukan</p>
            <p class="mt-2 text-sm leading-6 text-muted">
                Toko ini tidak dapat diakses atau tautan sudah tidak berlaku.
            </p>
        </section>

        <template v-else>
            <div class="px-4 py-4" :class="itemCount > 0 ? 'pb-[130px]' : ''">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-sm font-extrabold uppercase tracking-wide text-ink">PILIH PESANAN</h2>
                </div>

                <label class="sr-only" for="menu-search">Cari menu</label>
                <input
                    id="menu-search"
                    v-model="search"
                    type="search"
                    inputmode="search"
                    placeholder="cari lebih cepat..."
                    class="mt-3 block min-h-[44px] w-full rounded-lg border-2 border-stone-300 bg-white px-4 text-sm text-ink outline-none placeholder:text-stone-400 focus:border-info-600"
                >

                <div v-if="categories.length" class="mt-3 flex gap-2 overflow-x-auto pb-1">
                    <button
                        type="button"
                        class="shrink-0 rounded-full border-2 px-3 py-2 text-xs font-bold transition-colors"
                        :class="selectedCategory === null
                            ? 'border-ink bg-ink text-white'
                            : 'border-stone-300 text-muted active:bg-stone-100'"
                        @click="selectedCategory = null"
                    >Semua</button>
                    <button
                        v-for="category in categories"
                        :key="category"
                        type="button"
                        class="shrink-0 rounded-full border-2 px-3 py-2 text-xs font-bold transition-colors"
                        :class="selectedCategory === category
                            ? 'border-ink bg-ink text-white'
                            : 'border-stone-300 text-muted active:bg-stone-100'"
                        @click="selectedCategory = category"
                    >{{ category }}</button>
                </div>

                <p
                    v-if="cartMessage"
                    class="mt-3 bg-warning-50 px-3 py-2 text-xs leading-5 text-warning-700"
                    role="status"
                >{{ cartMessage }}</p>

                <div v-if="filteredProducts.length" class="mt-3">
                    <ProductCard
                        v-for="product in filteredProducts"
                        :key="product.id"
                        :product="product"
                        :quantity="quantityFor(product.id)"
                        @add="addItem(product)"
                        @increase="increment(product.id)"
                        @decrease="decrement(product.id)"
                    />
                </div>

                <div v-else class="py-8 text-center">
                    <p class="text-sm font-bold text-ink">Menu tidak ditemukan</p>
                    <p class="mt-1 text-sm text-muted">Coba kata kunci lain.</p>
                </div>
            </div>

            <div
                v-if="itemCount > 0"
                class="fixed bottom-0 left-1/2 z-40 w-full max-w-[480px] -translate-x-1/2 border-t-2 border-rose-700 bg-rose-600"
            >
                <div class="flex items-center justify-between gap-3 px-4 py-3">
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2">
                            <span class="text-xs font-extrabold uppercase tracking-wider text-white/80">TOTAL</span>
                            <RouterLink
                                :to="{ name: 'cart', params: { token: storeToken } }"
                                class="flex h-7 w-7 items-center justify-center rounded-full bg-white/20 text-white transition-colors active:bg-white/30"
                                aria-label="Lihat list pesanan"
                            >
                                <svg viewBox="0 0 24 24" fill="none" class="h-4 w-4" aria-hidden="true"><path d="m18 15-6-6-6 6" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </RouterLink>
                        </div>
                        <p class="mt-0.5 text-lg font-extrabold text-white">{{ subtotalLabel }}</p>
                        <p class="text-[10px] font-bold text-white/70">*tambahkan catatan</p>
                    </div>
                    <RouterLink
                        :to="{ name: 'confirm', params: { token: storeToken } }"
                        class="min-h-[48px] rounded-lg bg-white px-5 text-sm font-extrabold uppercase text-rose-700 transition-colors active:bg-stone-100 focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-rose-600 inline-flex items-center justify-center"
                    >PESAN &amp; ANTRI</RouterLink>
                </div>
            </div>
        </template>
    </AppShell>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import api, { getErrorMessage, isNotFound, isOrderingDisabled } from '../api';
import AppShell from '../components/AppShell.vue';
import ErrorState from '../components/ErrorState.vue';
import LoadingState from '../components/LoadingState.vue';
import ProductCard from '../components/ProductCard.vue';
import { useCart } from '../composables/useCart';
import { getQueueContext } from '../storage';

const route = useRoute();
const storeToken = computed(() => String(route.params.token ?? ''));
const queueContext = getQueueContext();
const accessToken = computed(() => String(queueContext?.access_token ?? ''));

const {
    itemCount,
    subtotalLabel,
    message: cartMessage,
    quantityFor,
    addItem,
    increment,
    decrement,
} = useCart(accessToken);

const storeName = computed(() => queueContext?.store_name ?? 'Toko');
const queueLabel = computed(() => queueContext?.formatted_number ?? '—');

const loading = ref(true);
const notFound = ref(false);
const orderingDisabled = ref(false);
const error = ref(null);
const products = ref([]);
const categories = ref([]);
const search = ref('');
const selectedCategory = ref(null);

const filteredProducts = computed(() => {
    const keyword = search.value.trim().toLowerCase();

    return products.value.filter((product) => {
        if (selectedCategory.value !== null && product.category !== selectedCategory.value) {
            return false;
        }

        if (keyword === '') {
            return true;
        }

        const haystack = [product.name, product.description, product.category]
            .filter((value) => typeof value === 'string')
            .join(' ')
            .toLowerCase();

        return haystack.includes(keyword);
    });
});

async function load() {
    loading.value = true;
    error.value = null;
    notFound.value = false;
    orderingDisabled.value = false;

    try {
        const response = await api.get(
            `/public/stores/${encodeURIComponent(storeToken.value)}/products`,
        );

        products.value = Array.isArray(response.data?.data?.products)
            ? response.data.data.products
            : [];
        categories.value = Array.isArray(response.data?.data?.categories)
            ? response.data.data.categories
            : [];
        document.title = `Menu ${storeName.value} - TAPZY`;
    } catch (requestError) {
        if (isNotFound(requestError)) {
            notFound.value = true;
        } else if (isOrderingDisabled(requestError)) {
            orderingDisabled.value = true;
        } else {
            error.value = getErrorMessage(requestError);
        }
    } finally {
        loading.value = false;
    }
}

onMounted(load);
</script>
