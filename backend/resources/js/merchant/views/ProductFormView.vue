<template>
    <section class="mx-auto max-w-2xl">
        <div class="mb-4 flex items-center gap-3">
            <RouterLink :to="editing ? `/products/${route.params.id}` : '/products'" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-line bg-white text-muted hover:bg-canvas hover:text-ink" aria-label="Kembali">
                <AppIcon name="arrow-left" size="sm" />
            </RouterLink>
            <div class="min-w-0 flex-1">
                <p class="merchant-eyebrow">Daftar menu</p>
                <h1 class="merchant-page-title mt-0.5">{{ editing ? 'Edit menu' : 'Tambah menu' }}</h1>
            </div>
        </div>

        <div v-if="loading" class="space-y-3">
            <div class="merchant-card h-48 merchant-skeleton" />
            <div class="merchant-card h-64 merchant-skeleton" />
        </div>

        <form v-else class="space-y-3" @submit.prevent="save">
            <section class="merchant-card p-4 sm:p-5">
                <div class="flex items-center gap-2">
                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-brand-50 text-brand-600"><AppIcon name="bag" size="sm" /></span>
                    <div>
                        <h2 class="text-sm font-bold text-ink">Informasi menu</h2>
                        <p class="text-xs text-muted">Nama, deskripsi, dan harga jual.</p>
                    </div>
                </div>

                <label class="merchant-label mt-4">
                    Nama menu <span class="text-brand-600">*</span>
                    <input v-model="form.name" class="merchant-input" required maxlength="150" placeholder="Contoh: Nasi Goreng" :aria-invalid="Boolean(errors.name)">
                    <FieldError :errors="errors.name" />
                </label>

                <label class="merchant-label mt-3">
                    Deskripsi
                    <textarea v-model="form.description" class="merchant-input min-h-24 resize-y" rows="3" placeholder="Bahan, porsi, atau info lain" />
                    <FieldError :errors="errors.description" />
                </label>

                <div class="mt-3 grid grid-cols-2 gap-3">
                    <label class="merchant-label">
                        Harga <span class="text-brand-600">*</span>
                        <input v-model="form.price" class="merchant-input" required min="0" step="0.01" type="number" inputmode="decimal" :aria-invalid="Boolean(errors.price)">
                        <FieldError :errors="errors.price" />
                    </label>
                    <label class="merchant-label">
                        Kategori
                        <input v-model="form.category" class="merchant-input" maxlength="100" placeholder="Contoh: Makanan" :aria-invalid="Boolean(errors.category)">
                        <FieldError :errors="errors.category" />
                    </label>
                </div>

                <label class="merchant-label mt-3">
                    URL gambar
                    <input v-model="form.image_url" class="merchant-input" type="url" placeholder="https://..." :aria-invalid="Boolean(errors.image_url)">
                    <FieldError :errors="errors.image_url" />
                </label>
            </section>

            <section class="merchant-card p-4 sm:p-5">
                <h2 class="text-sm font-bold text-ink">Status menu</h2>
                <p class="mt-1 text-xs leading-5 text-muted">Status tampil dan status ketersediaan memiliki arti berbeda.</p>

                <div class="mt-3 space-y-2">
                    <label class="flex items-center justify-between gap-4 rounded-2xl border border-line p-3">
                        <span>
                            <span class="block text-sm font-bold text-ink">Tampilkan menu</span>
                            <span class="mt-0.5 block text-xs text-muted">{{ form.is_active ? 'Menu terlihat oleh pelanggan.' : 'Menu disembunyikan dari pelanggan.' }}</span>
                        </span>
                        <button type="button" role="switch" :aria-checked="form.is_active" class="relative h-7 w-12 shrink-0 rounded-full transition-colors" :class="form.is_active ? 'bg-info-600' : 'bg-stone-300'" @click="form.is_active = !form.is_active">
                            <span class="absolute top-1 h-5 w-5 rounded-full bg-white shadow-sm transition-all" :class="form.is_active ? 'left-6' : 'left-1'" />
                        </button>
                    </label>

                    <label class="flex items-center justify-between gap-4 rounded-2xl border border-line p-3">
                        <span>
                            <span class="block text-sm font-bold text-ink">Tersedia</span>
                            <span class="mt-0.5 block text-xs text-muted">{{ form.is_available ? 'Menu bisa dipesan.' : 'Menu ditandai habis.' }}</span>
                        </span>
                        <button type="button" role="switch" :aria-checked="form.is_available" class="relative h-7 w-12 shrink-0 rounded-full transition-colors" :class="form.is_available ? 'bg-success-600' : 'bg-stone-300'" @click="form.is_available = !form.is_available">
                            <span class="absolute top-1 h-5 w-5 rounded-full bg-white shadow-sm transition-all" :class="form.is_available ? 'left-6' : 'left-1'" />
                        </button>
                    </label>
                </div>
                <FieldError :errors="errors.is_active" />
                <FieldError :errors="errors.is_available" />
            </section>

            <p v-if="error" role="alert" class="rounded-2xl border border-brand-200 bg-brand-50 p-3 text-sm text-brand-700">{{ error }}</p>

            <button type="submit" class="merchant-btn-primary w-full" :disabled="saving" :aria-busy="saving">
                <span v-if="saving" class="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" />
                <AppIcon v-else name="check" size="sm" :stroke-width="2.2" />
                {{ saving ? 'Menyimpan...' : editing ? 'Simpan perubahan' : 'Tambah menu' }}
            </button>
        </form>
    </section>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { createProduct, errorMessage, getProduct, updateProduct } from '../api';
import AppIcon from '../components/AppIcon.vue';
import FieldError from '../components/FieldError.vue';
import { useToast } from '../toast';

const route = useRoute();
const router = useRouter();
const toast = useToast();
const editing = Boolean(route.params.id);
const loading = ref(editing);
const saving = ref(false);
const error = ref('');
const errors = ref({});
const form = reactive({ name: '', description: '', price: '0.00', category: '', image_url: '', is_available: true, is_active: true });

async function load() {
    if (!editing) return;

    try {
        Object.assign(form, await getProduct(route.params.id));
    } catch (exception) {
        error.value = errorMessage(exception);
    } finally {
        loading.value = false;
    }
}

async function save() {
    if (saving.value) return;

    saving.value = true;
    error.value = '';
    errors.value = {};

    try {
        const product = editing
            ? await updateProduct(route.params.id, { ...form })
            : await createProduct({ ...form });
        toast.success(editing ? 'Menu berhasil diperbarui.' : 'Menu berhasil ditambahkan.');
        await router.push(`/products/${product.id}`);
    } catch (exception) {
        errors.value = exception?.response?.data?.errors ?? {};
        error.value = Object.keys(errors.value).length ? 'Periksa kolom yang ditandai.' : errorMessage(exception);
        toast.error(error.value);
    } finally {
        saving.value = false;
    }
}

onMounted(load);
</script>
