<template>
    <AppShell :store-name="storeName" sticky-header>
        <template #subheader>
            <div class="bg-info-600 px-4 py-2.5 text-white sm:px-6">
                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <span class="text-[11px] font-semibold uppercase tracking-wide text-info-100">Nomor Antrian</span>
                        <span class="rounded-lg bg-white/15 px-2.5 py-0.5 text-base font-extrabold tabular-nums tracking-tight text-white">{{ queueLabel }}</span>
                    </div>
                    <span class="rounded-full bg-white/15 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide text-white">1. Pilih Menu</span>
                </div>
            </div>
        </template>

        <LoadingState v-if="loading" />

        <ErrorState
            v-else-if="error"
            :message="error"
            @retry="load"
        />

        <section
            v-else-if="orderingDisabled"
            class="mx-4 my-6 rounded-3xl border border-warning-200 bg-white px-5 py-8 text-center shadow-card sm:mx-6"
        >
            <p class="text-base font-extrabold text-warning-800">Pemesanan menu tidak tersedia</p>
            <p class="mt-2 text-sm leading-6 text-warning-700">
                Toko ini hanya menggunakan antrean.
            </p>
            <RouterLink
                :to="{ name: 'store', params: { token: storeToken } }"
                class="mt-5 inline-flex min-h-[48px] items-center justify-center rounded-xl bg-warning-700 px-5 text-sm font-extrabold text-white"
            >Kembali ke toko</RouterLink>
        </section>

        <section
            v-else-if="notFound"
            class="mx-4 my-6 rounded-3xl border border-line bg-white px-5 py-8 text-center shadow-card sm:mx-6"
        >
            <p class="text-base font-extrabold text-ink">Menu tidak ditemukan</p>
            <p class="mt-2 text-sm leading-6 text-muted">
                Toko ini tidak dapat diakses atau tautan sudah tidak berlaku.
            </p>
        </section>

        <template v-else>
            <div class="flex-1 px-4 py-5 sm:px-6">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-[0.14em] text-brand-700">Daftar Menu</p>
                        <h2 class="mt-0.5 text-xl font-bold tracking-[-0.025em] text-ink">Pilih pesanan Anda</h2>
                    </div>
                    <RouterLink
                        v-if="accessToken"
                        :to="{ name: 'order-success', params: { accessToken } }"
                        class="rounded-xl border border-line bg-white px-3 py-2 text-xs font-semibold text-ink shadow-sm transition-colors hover:border-brand-200 hover:bg-brand-50/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2"
                    >Status Antrean</RouterLink>
                </div>

                <label class="sr-only" for="menu-search">Cari menu</label>
                <div class="relative mt-3.5">
                    <svg viewBox="0 0 24 24" fill="none" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-stone-400" aria-hidden="true">
                        <path d="m21 21-4.35-4.35M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <input
                        id="menu-search"
                        v-model="search"
                        type="search"
                        inputmode="search"
                        placeholder="Cari menu favorit Anda..."
                        class="block min-h-[48px] w-full rounded-xl border border-line bg-white pl-10 pr-4 text-sm font-medium text-ink outline-none transition-colors placeholder:text-stone-400 focus:border-brand-600 focus:ring-2 focus:ring-brand-100"
                    >
                </div>

                <div v-if="categories.length" class="mt-3.5 flex gap-2 overflow-x-auto pb-1">
                    <button
                        type="button"
                        class="min-h-[38px] shrink-0 rounded-full border px-3.5 py-1.5 text-xs font-extrabold transition-colors"
                        :class="selectedCategory === null
                            ? 'border-brand-600 bg-brand-600 text-white shadow-sm'
                            : 'border-line bg-white text-muted hover:border-brand-200 hover:text-brand-700 active:bg-stone-100'"
                        @click="selectedCategory = null"
                    >Semua</button>
                    <button
                        v-for="category in categories"
                        :key="category"
                        type="button"
                        class="min-h-[38px] shrink-0 rounded-full border px-3.5 py-1.5 text-xs font-extrabold transition-colors"
                        :class="selectedCategory === category
                            ? 'border-brand-600 bg-brand-600 text-white shadow-sm'
                            : 'border-line bg-white text-muted hover:border-brand-200 hover:text-brand-700 active:bg-stone-100'"
                        @click="selectedCategory = category"
                    >{{ category }}</button>
                </div>

                <p
                    v-if="cartMessage"
                    class="mt-3 rounded-xl border border-warning-200 bg-warning-50 px-3.5 py-2.5 text-xs font-semibold leading-5 text-warning-800"
                    role="status"
                >{{ cartMessage }}</p>

                <div v-if="filteredProducts.length" class="mt-4 space-y-3">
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

                <div v-else class="mt-4 rounded-2xl border border-line bg-white px-5 py-10 text-center">
                    <p class="text-sm font-extrabold text-ink">Menu tidak ditemukan</p>
                    <p class="mt-1 text-sm text-muted">Coba kata kunci atau kategori lain.</p>
                </div>
            </div>
        </template>

        <template v-if="!loading && !error && !orderingDisabled && !notFound" #bottom>
            <div class="flex items-center justify-between gap-3 px-4 py-3 sm:px-6">
                <div class="min-w-0 flex-1">
                        <p class="text-xs font-semibold uppercase tracking-wide text-muted">
                        {{ itemCount > 0 ? `Total (${itemCount} item)` : 'Belum ada pilihan' }}
                    </p>
                    <p class="mt-0.5 text-lg font-extrabold tabular-nums tracking-tight" :class="itemCount > 0 ? 'text-ink' : 'text-stone-400'">
                        {{ itemCount > 0 ? subtotalLabel : 'Rp 0' }}
                    </p>
                </div>
                <RouterLink
                    v-if="itemCount > 0"
                    :to="{ name: 'cart', params: { token: storeToken } }"
                    class="inline-flex min-h-[48px] shrink-0 items-center justify-center rounded-xl bg-success-600 px-5 text-sm font-bold uppercase tracking-wide text-white shadow-sm transition-colors hover:bg-success-700 hover:shadow-md active:bg-success-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-success-600 focus-visible:ring-offset-2"
                >PESAN &amp; ANTRI</RouterLink>
                <button
                    v-else
                    type="button"
                    disabled
                    class="inline-flex min-h-[48px] shrink-0 cursor-not-allowed items-center justify-center rounded-xl bg-stone-200 px-5 text-sm font-extrabold text-stone-500"
                >Pilih menu dulu</button>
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
