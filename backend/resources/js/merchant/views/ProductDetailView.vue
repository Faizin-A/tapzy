<template>
    <section class="mx-auto max-w-2xl">
        <div class="mb-4 flex items-center gap-3">
            <RouterLink to="/products" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-line bg-white text-muted hover:bg-canvas hover:text-ink" aria-label="Kembali ke daftar menu">
                <AppIcon name="arrow-left" size="sm" />
            </RouterLink>
            <div class="min-w-0 flex-1">
                <p class="merchant-eyebrow">Daftar menu</p>
                <h1 class="merchant-page-title mt-0.5 truncate">Detail menu</h1>
            </div>
            <RouterLink v-if="product" :to="`/products/${product.id}/edit`" class="merchant-btn-secondary px-3 py-2.5 text-xs">
                <AppIcon name="edit" size="sm" />
                Edit
            </RouterLink>
        </div>

        <div v-if="loading" class="space-y-3">
            <div class="merchant-card h-52 merchant-skeleton" />
            <div class="merchant-card h-40 merchant-skeleton" />
        </div>

        <div v-else-if="error && !product" class="rounded-2xl border border-brand-200 bg-brand-50 p-5 text-sm text-brand-700">
            {{ error }}
            <button type="button" class="mt-3 font-bold underline" @click="load">Coba lagi</button>
        </div>

        <template v-else-if="product">
            <p v-if="error" role="alert" class="mb-3 rounded-2xl border border-brand-200 bg-brand-50 p-3 text-sm text-brand-700">{{ error }}</p>

            <section class="overflow-hidden merchant-card">
                <div class="flex h-48 items-center justify-center bg-canvas text-stone-400">
                    <img v-if="product.image_url" :src="product.image_url" :alt="product.name" class="h-full w-full object-cover">
                    <AppIcon v-else name="bag" size="xl" />
                </div>
                <div class="p-4 sm:p-5">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="text-xl font-extrabold tracking-tight text-ink">{{ product.name }}</h2>
                            <p class="mt-1 text-lg font-extrabold text-brand-600">{{ formatCurrency(product.price) }}</p>
                            <p class="mt-1 text-xs text-muted">{{ product.category || 'Tanpa kategori' }}</p>
                        </div>
                        <div class="flex shrink-0 flex-col items-end gap-1.5">
                            <span class="rounded-full px-2.5 py-1 text-[0.6875rem] font-bold" :class="product.is_available ? 'bg-success-50 text-success-700' : 'bg-brand-50 text-brand-700'">
                                {{ product.is_available ? 'Tersedia' : 'Habis' }}
                            </span>
                            <span class="rounded-full px-2.5 py-1 text-[0.6875rem] font-bold" :class="product.is_active ? 'bg-info-50 text-info-700' : 'bg-stone-100 text-stone-500'">
                                {{ product.is_active ? 'Tampil' : 'Disembunyikan' }}
                            </span>
                        </div>
                    </div>
                    <p class="mt-4 text-sm leading-6 text-stone-600">{{ product.description || 'Belum ada deskripsi menu.' }}</p>
                </div>
            </section>

            <section class="mt-3 merchant-card p-4 sm:p-5">
                <h2 class="text-sm font-bold text-ink">Atur status</h2>
                <p class="mt-1 text-xs leading-5 text-muted">Tampil mengatur visibilitas. Tersedia mengatur apakah menu bisa dipesan.</p>
                <div class="mt-3 grid gap-2 sm:grid-cols-2">
                    <button type="button" class="flex items-center justify-between gap-3 rounded-xl border border-line px-3 py-2.5 text-left disabled:opacity-55" :disabled="busyKey === 'active'" @click="toggleStatus('is_active')">
                        <span>
                            <span class="block text-xs font-bold text-ink">{{ product.is_active ? 'Sembunyikan menu' : 'Tampilkan menu' }}</span>
                            <span class="block text-[0.6875rem] text-muted">{{ product.is_active ? 'Saat ini terlihat' : 'Saat ini disembunyikan' }}</span>
                        </span>
                        <AppIcon :name="product.is_active ? 'eye-off' : 'eye'" size="sm" class="text-muted" />
                    </button>
                    <button type="button" class="flex items-center justify-between gap-3 rounded-xl border border-line px-3 py-2.5 text-left disabled:opacity-55" :disabled="busyKey === 'available'" @click="toggleStatus('is_available')">
                        <span>
                            <span class="block text-xs font-bold text-ink">{{ product.is_available ? 'Tandai habis' : 'Tandai tersedia' }}</span>
                            <span class="block text-[0.6875rem] text-muted">{{ product.is_available ? 'Saat ini bisa dipesan' : 'Saat ini habis' }}</span>
                        </span>
                        <AppIcon :name="product.is_available ? 'close' : 'check'" size="sm" class="text-muted" />
                    </button>
                </div>
            </section>

            <button type="button" class="mt-3 flex w-full items-center justify-center gap-2 rounded-2xl border border-brand-200 bg-white px-4 py-3 text-sm font-bold text-brand-700 hover:bg-brand-50" :disabled="busyKey === 'delete'" @click="deleteOpen = true">
                <AppIcon name="trash" size="sm" />
                Hapus menu
            </button>
        </template>

        <ConfirmDialog
            :open="deleteOpen"
            title="Hapus menu?"
            :message="product ? `${product.name} akan dihapus dari daftar menu. Data pesanan lama tetap tersimpan.` : ''"
            confirm-label="Ya, hapus"
            cancel-label="Tidak"
            tone="danger"
            :busy="busyKey === 'delete'"
            @cancel="deleteOpen = false"
            @confirm="remove"
        />
    </section>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { deleteProduct, errorMessage, getProduct, updateProductStatus } from '../api';
import AppIcon from '../components/AppIcon.vue';
import ConfirmDialog from '../components/ConfirmDialog.vue';
import { formatCurrency } from '../queueDisplay';
import { useToast } from '../toast';

const route = useRoute();
const router = useRouter();
const toast = useToast();
const product = ref(null);
const loading = ref(true);
const error = ref('');
const busyKey = ref(null);
const deleteOpen = ref(false);

async function load() {
    try {
        product.value = await getProduct(route.params.id);
        error.value = '';
    } catch (exception) {
        error.value = errorMessage(exception);
    } finally {
        loading.value = false;
    }
}

async function toggleStatus(field) {
    if (!product.value || busyKey.value) return;

    busyKey.value = field === 'is_active' ? 'active' : 'available';
    error.value = '';

    try {
        product.value = await updateProductStatus(product.value.id, { [field]: !product.value[field] });
        toast.success(field === 'is_active'
            ? (product.value.is_active ? 'Menu ditampilkan.' : 'Menu disembunyikan.')
            : (product.value.is_available ? 'Menu ditandai tersedia.' : 'Menu ditandai habis.'));
    } catch (exception) {
        error.value = errorMessage(exception);
        toast.error(error.value);
    } finally {
        busyKey.value = null;
    }
}

async function remove() {
    if (!product.value || busyKey.value === 'delete') return;

    busyKey.value = 'delete';
    error.value = '';

    try {
        await deleteProduct(product.value.id);
        toast.success('Menu berhasil dihapus.');
        await router.replace('/products');
    } catch (exception) {
        error.value = errorMessage(exception);
        toast.error(error.value);
    } finally {
        busyKey.value = null;
        deleteOpen.value = false;
    }
}

onMounted(load);
</script>
