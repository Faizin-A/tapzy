<template>
    <section class="mx-auto max-w-3xl">
        <div class="mb-4 flex items-center gap-3">
            <RouterLink to="/profile" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-line bg-white text-muted hover:bg-canvas hover:text-ink" aria-label="Kembali ke akun">
                <AppIcon name="arrow-left" size="sm" />
            </RouterLink>
            <div class="min-w-0 flex-1">
                <p class="merchant-eyebrow">AKUN</p>
                <h1 class="merchant-page-title mt-0.5">Daftar menu</h1>
            </div>
            <RouterLink to="/products/new" class="merchant-btn-primary px-3 py-2.5 text-xs">
                <AppIcon name="plus" size="sm" :stroke-width="2.2" />
                Tambah
            </RouterLink>
        </div>

        <p v-if="error" role="alert" class="mb-3 rounded-2xl border border-brand-200 bg-brand-50 p-3 text-sm text-brand-700">
            {{ error }}
            <button type="button" class="ml-1 font-bold underline" @click="load">Coba lagi</button>
        </p>

        <label class="relative block">
            <span class="sr-only">Cari produk</span>
            <AppIcon name="search" size="sm" class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-stone-400" />
            <input v-model="search" class="merchant-input mt-0 pl-10" placeholder="Cari menu atau kategori..." autocomplete="off">
        </label>

        <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs text-muted">
            <p>{{ meta ? `${meta.total} menu` : 'Memuat menu...' }}</p>
            <p class="flex items-center gap-1.5"><span class="h-1.5 w-1.5 rounded-full bg-success-600" /> Tersedia <span class="text-stone-300">·</span> <span class="h-1.5 w-1.5 rounded-full bg-stone-300" /> Disembunyikan</p>
        </div>

        <div v-if="loading" class="mt-3 space-y-2.5">
            <div v-for="index in 4" :key="index" class="merchant-card h-28 merchant-skeleton" />
        </div>

        <div v-else-if="!products.length" class="mt-3 merchant-card px-5 py-9 text-center">
            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-canvas text-stone-400"><AppIcon name="bag" size="lg" /></span>
            <h2 class="mt-3 text-base font-bold text-ink">{{ search ? 'Menu tidak ditemukan' : 'Belum ada menu' }}</h2>
            <p class="mx-auto mt-1 max-w-xs text-sm leading-6 text-muted">{{ search ? 'Coba kata kunci lain.' : 'Tambahkan produk pertama agar pelanggan bisa memesan.' }}</p>
            <RouterLink v-if="!search" to="/products/new" class="merchant-btn-primary mt-4 inline-flex">
                <AppIcon name="plus" size="sm" />
                Tambah menu
            </RouterLink>
        </div>

        <div v-else class="mt-3 space-y-2.5">
            <article v-for="product in products" :key="product.id" class="merchant-card p-3" :class="!product.is_active ? 'opacity-65' : ''">
                <div class="flex items-start gap-3">
                    <div class="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-canvas text-stone-400">
                        <img v-if="product.image_url" :src="product.image_url" :alt="product.name" class="h-full w-full object-cover" loading="lazy">
                        <AppIcon v-else name="bag" size="md" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-bold text-ink">{{ product.name }}</p>
                                <p class="mt-0.5 text-sm font-extrabold text-brand-600">{{ formatCurrency(product.price) }}</p>
                                <p class="mt-0.5 truncate text-xs text-muted">{{ product.category || 'Tanpa kategori' }}</p>
                            </div>
                            <div class="flex shrink-0 flex-col items-end gap-1.5">
                                <span class="rounded-full px-2 py-0.5 text-[0.625rem] font-bold" :class="product.is_available ? 'bg-success-50 text-success-700' : 'bg-brand-50 text-brand-700'">
                                    {{ product.is_available ? 'Tersedia' : 'Habis' }}
                                </span>
                                <span class="rounded-full px-2 py-0.5 text-[0.625rem] font-bold" :class="product.is_active ? 'bg-info-50 text-info-700' : 'bg-stone-100 text-stone-500'">
                                    {{ product.is_active ? 'Tampil' : 'Disembunyikan' }}
                                </span>
                            </div>
                        </div>

                        <div class="mt-2.5 flex flex-wrap items-center gap-1.5 border-t border-line/80 pt-2.5">
                            <RouterLink :to="`/products/${product.id}`" class="rounded-lg bg-canvas px-2.5 py-1.5 text-[0.6875rem] font-bold text-stone-600 hover:bg-stone-100">Detail</RouterLink>
                            <RouterLink :to="`/products/${product.id}/edit`" class="rounded-lg bg-canvas px-2.5 py-1.5 text-[0.6875rem] font-bold text-stone-600 hover:bg-stone-100">Edit</RouterLink>
                            <button type="button" class="rounded-lg px-2.5 py-1.5 text-[0.6875rem] font-bold disabled:opacity-50" :class="product.is_available ? 'bg-brand-50 text-brand-700' : 'bg-success-50 text-success-700'" :disabled="busyKey === `availability-${product.id}`" @click="toggleStatus(product, 'is_available')">
                                {{ product.is_available ? 'Tandai habis' : 'Tandai tersedia' }}
                            </button>
                            <button type="button" class="rounded-lg px-2.5 py-1.5 text-[0.6875rem] font-bold disabled:opacity-50" :class="product.is_active ? 'bg-stone-100 text-stone-600' : 'bg-info-50 text-info-700'" :disabled="busyKey === `active-${product.id}`" @click="toggleStatus(product, 'is_active')">
                                {{ product.is_active ? 'Sembunyikan' : 'Tampilkan' }}
                            </button>
                            <button type="button" class="ml-auto rounded-lg px-2 py-1.5 text-[0.6875rem] font-bold text-brand-600 hover:bg-brand-50" :disabled="busy" @click="askDelete(product)">Hapus</button>
                        </div>
                    </div>
                </div>
            </article>
        </div>

        <div v-if="meta?.last_page > 1" class="mt-4 flex items-center justify-between gap-2">
            <button type="button" class="merchant-btn-secondary px-3 py-2 text-xs" :disabled="!links?.prev || loading" @click="changePage(page - 1)">Sebelumnya</button>
            <span class="text-xs font-semibold text-muted">{{ meta.current_page }} / {{ meta.last_page }}</span>
            <button type="button" class="merchant-btn-secondary px-3 py-2 text-xs" :disabled="!links?.next || loading" @click="changePage(page + 1)">Berikutnya</button>
        </div>

        <ConfirmDialog
            :open="deleteState.open"
            title="Hapus menu?"
            :message="deleteState.product ? `${deleteState.product.name} akan dihapus dari daftar menu. Data pesanan lama tetap tersimpan.` : ''"
            confirm-label="Ya, hapus"
            cancel-label="Tidak"
            tone="danger"
            :busy="Boolean(busyKey)"
            @cancel="closeDelete"
            @confirm="remove"
        />
    </section>
</template>

<script setup>
import { onMounted, reactive, ref, watch } from 'vue';
import { RouterLink } from 'vue-router';
import { deleteProduct, errorMessage, listProducts, updateProductStatus } from '../api';
import AppIcon from '../components/AppIcon.vue';
import ConfirmDialog from '../components/ConfirmDialog.vue';
import { formatCurrency } from '../queueDisplay';
import { useToast } from '../toast';

const toast = useToast();
const products = ref([]);
const meta = ref(null);
const links = ref(null);
const search = ref('');
const page = ref(1);
const loading = ref(true);
const error = ref('');
const busy = ref(false);
const busyKey = ref(null);
const deleteState = reactive({ open: false, product: null });
let searchTimer = null;

async function load() {
    loading.value = true;
    error.value = '';

    try {
        const response = await listProducts({ search: search.value || undefined, page: page.value, per_page: 15, sort: 'created_at', direction: 'desc' });
        products.value = response.data ?? [];
        meta.value = response.meta ?? null;
        links.value = response.links ?? null;
    } catch (exception) {
        error.value = errorMessage(exception);
    } finally {
        loading.value = false;
    }
}

function changePage(nextPage) {
    page.value = nextPage;
    load();
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

async function toggleStatus(product, field) {
    if (busyKey.value) return;

    busyKey.value = `${field === 'is_active' ? 'active' : 'availability'}-${product.id}`;
    error.value = '';

    try {
        const updated = await updateProductStatus(product.id, { [field]: !product[field] });
        const index = products.value.findIndex((item) => item.id === product.id);
        if (index >= 0) products.value[index] = updated;
        toast.success(field === 'is_active'
            ? (updated.is_active ? 'Menu ditampilkan.' : 'Menu disembunyikan.')
            : (updated.is_available ? 'Menu ditandai tersedia.' : 'Menu ditandai habis.'));
    } catch (exception) {
        error.value = errorMessage(exception);
        toast.error(error.value);
    } finally {
        busyKey.value = null;
    }
}

function askDelete(product) {
    deleteState.open = true;
    deleteState.product = product;
}

function closeDelete() {
    deleteState.open = false;
    deleteState.product = null;
}

async function remove() {
    if (!deleteState.product || busy.value) return;

    busy.value = true;
    busyKey.value = 'delete';
    error.value = '';

    try {
        await deleteProduct(deleteState.product.id);
        toast.success('Menu berhasil dihapus.');
        closeDelete();
        await load();
    } catch (exception) {
        error.value = errorMessage(exception);
        toast.error(error.value);
    } finally {
        busy.value = false;
        busyKey.value = null;
    }
}

watch(search, () => {
    if (searchTimer) window.clearTimeout(searchTimer);
    searchTimer = window.setTimeout(() => {
        page.value = 1;
        load();
    }, 300);
});

onMounted(load);
</script>
