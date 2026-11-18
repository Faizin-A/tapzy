<template>
    <section class="mx-auto max-w-3xl">
        <div class="mb-4 flex items-center gap-3">
            <RouterLink to="/queues" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-line bg-white text-muted hover:bg-canvas hover:text-ink" aria-label="Kembali ke daftar antrean">
                <AppIcon name="arrow-left" size="sm" />
            </RouterLink>
            <div class="min-w-0 flex-1">
                <p class="merchant-eyebrow">Antrean manual</p>
                <h1 class="merchant-page-title mt-0.5">{{ step === 1 ? 'Pilih pesanan' : 'Data pelanggan' }}</h1>
            </div>
            <span class="shrink-0 rounded-full bg-white px-2.5 py-1 text-[0.625rem] font-bold text-muted ring-1 ring-line">{{ step }}/2</span>
        </div>

        <div class="mb-4 grid grid-cols-2 gap-2" aria-label="Langkah pembuatan antrean">
            <div class="h-1 rounded-full" :class="step >= 1 ? 'bg-brand-600' : 'bg-line'" />
            <div class="h-1 rounded-full" :class="step >= 2 ? 'bg-brand-600' : 'bg-line'" />
        </div>

        <p v-if="error" role="alert" class="mb-3 rounded-2xl border border-brand-200 bg-brand-50 p-3 text-sm text-brand-700">{{ error }}</p>

        <template v-if="step === 1">
            <div v-if="profileLoading" class="space-y-3">
                <div class="merchant-card h-24 merchant-skeleton" />
                <div class="merchant-card h-40 merchant-skeleton" />
            </div>

            <div v-else-if="!orderingEnabled" class="merchant-card p-5 text-center">
                <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-cyan-50 text-cyan-700">
                    <AppIcon name="users" size="lg" />
                </span>
                <h2 class="mt-3 text-base font-bold text-ink">Toko menerima antrean saja</h2>
                <p class="mx-auto mt-1 max-w-sm text-sm leading-6 text-muted">Mode pemesanan tidak aktif. Anda tetap bisa membuat antrean manual tanpa pesanan.</p>
                <button type="button" class="merchant-btn-primary mt-4 w-full sm:w-auto" @click="step = 2">
                    Lanjut isi data pelanggan
                </button>
            </div>

            <template v-else>
                <div class="sticky top-[8.8rem] z-20 -mx-1 mb-3 bg-canvas/95 px-1 py-1 backdrop-blur sm:top-[9.6rem]">
                    <label class="relative block">
                        <span class="sr-only">Cari menu</span>
                        <AppIcon name="search" size="sm" class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-stone-400" />
                        <input v-model="search" class="merchant-input mt-0 pl-10" placeholder="Cari menu..." autocomplete="off">
                    </label>
                </div>

                <div v-if="productsLoading" class="space-y-2.5">
                    <div v-for="index in 4" :key="index" class="merchant-card h-24 merchant-skeleton" />
                </div>
                <div v-else-if="!filteredProducts.length" class="merchant-card px-5 py-8 text-center">
                    <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-canvas text-stone-400">
                        <AppIcon name="search" size="lg" />
                    </span>
                    <p class="mt-3 text-sm font-semibold text-ink">{{ products.length ? 'Menu tidak ditemukan.' : 'Belum ada menu aktif.' }}</p>
                    <p class="mt-1 text-xs text-muted">{{ products.length ? 'Coba kata kunci lain.' : 'Tambahkan menu melalui AKUN → Daftar menu.' }}</p>
                </div>

                <div v-else class="space-y-2.5">
                    <article v-for="product in filteredProducts" :key="product.id" class="merchant-card p-3" :class="!product.is_available ? 'opacity-60' : ''">
                        <div class="flex items-start gap-3">
                            <div class="flex h-14 w-14 shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-canvas text-stone-400">
                                <img v-if="product.image_url" :src="product.image_url" :alt="product.name" class="h-full w-full object-cover" loading="lazy">
                                <AppIcon v-else name="bag" size="md" />
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-bold text-ink">{{ product.name }}</p>
                                        <p class="mt-0.5 text-sm font-extrabold text-brand-600">{{ formatCurrency(product.price) }}</p>
                                    </div>
                                    <span v-if="!product.is_available" class="shrink-0 rounded-full bg-brand-50 px-2 py-0.5 text-[0.625rem] font-bold text-brand-700">Habis</span>
                                    <button
                                        v-else-if="!cart[product.id]?.quantity"
                                        type="button"
                                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-ink text-white hover:bg-stone-700"
                                        :aria-label="`Tambah ${product.name}`"
                                        @click="increment(product)"
                                    >
                                        <AppIcon name="plus" size="sm" :stroke-width="2.4" />
                                    </button>
                                </div>
                                <p v-if="product.category" class="mt-0.5 text-xs text-muted">{{ product.category }}</p>
                                <p v-if="product.description" class="mt-1 line-clamp-2 text-xs leading-5 text-muted">{{ product.description }}</p>

                                <div v-if="cart[product.id]?.quantity" class="mt-2.5">
                                    <div class="flex items-center justify-between gap-3">
                                        <div class="flex items-center rounded-xl border border-line bg-white p-0.5">
                                            <button type="button" class="flex h-8 w-8 items-center justify-center rounded-lg text-muted hover:bg-canvas" :aria-label="`Kurangi ${product.name}`" @click="decrement(product)">
                                                <span class="text-lg leading-none">−</span>
                                            </button>
                                            <span class="w-8 text-center text-sm font-extrabold text-ink">{{ cart[product.id].quantity }}</span>
                                            <button type="button" class="flex h-8 w-8 items-center justify-center rounded-lg text-muted hover:bg-canvas disabled:opacity-40" :disabled="cart[product.id].quantity >= 99" :aria-label="`Tambah ${product.name}`" @click="increment(product)">
                                                <AppIcon name="plus" size="xs" :stroke-width="2.4" />
                                            </button>
                                        </div>
                                        <p class="text-sm font-extrabold text-ink">{{ formatCurrency(Number(product.price) * cart[product.id].quantity) }}</p>
                                    </div>
                                    <input v-model="cart[product.id].notes" class="merchant-input mt-2 py-2 text-xs" maxlength="255" :placeholder="`Catatan untuk ${product.name} (opsional)`">
                                </div>
                            </div>
                        </div>
                    </article>
                </div>

                <div v-if="cartItems.length" class="sticky bottom-[5.4rem] z-20 mt-4 rounded-2xl border border-line bg-white/95 p-3 shadow-float backdrop-blur">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <p class="text-xs text-muted">{{ itemCount }} item dipilih</p>
                            <p class="text-lg font-extrabold tracking-tight text-ink">{{ formatCurrency(cartTotal) }}</p>
                        </div>
                        <button type="button" class="merchant-btn-primary" @click="step = 2">
                            Lanjut
                            <AppIcon name="arrow-right" size="sm" />
                        </button>
                    </div>
                </div>
                <div v-else class="mt-4">
                    <button type="button" class="merchant-btn-secondary w-full" @click="step = 2">
                        Lanjut tanpa pesanan
                        <AppIcon name="arrow-right" size="sm" />
                    </button>
                </div>
            </template>
        </template>

        <form v-else class="space-y-3" @submit.prevent="submit">
            <section class="merchant-card p-4 sm:p-5">
                <div class="flex items-center gap-2">
                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-info-50 text-info-600">
                        <AppIcon name="user" size="sm" />
                    </span>
                    <div>
                        <h2 class="text-sm font-bold text-ink">Informasi pelanggan</h2>
                        <p class="text-xs text-muted">Nama wajib diisi. WhatsApp opsional.</p>
                    </div>
                </div>

                <label class="merchant-label mt-4">
                    Nama pelanggan <span class="text-brand-600">*</span>
                    <input v-model.trim="form.customer_name" class="merchant-input" maxlength="100" required placeholder="Contoh: Budi" :aria-invalid="Boolean(errors.customer_name)">
                    <FieldError :errors="errors.customer_name" />
                </label>

                <label class="merchant-label mt-3">
                    Nomor WhatsApp
                    <input v-model.trim="form.customer_phone" class="merchant-input" maxlength="30" inputmode="tel" placeholder="08xxxxxxxxxx" :aria-invalid="Boolean(errors.customer_phone)">
                    <FieldError :errors="errors.customer_phone" />
                </label>

                <label class="merchant-label mt-3">
                    Catatan antrean
                    <textarea v-model="form.queue_notes" class="merchant-input min-h-20 resize-y" maxlength="1000" placeholder="Contoh: ambil di meja kasir" />
                    <FieldError :errors="errors.queue_notes" />
                </label>
            </section>

            <section v-if="orderingEnabled" class="merchant-card p-4 sm:p-5">
                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-success-50 text-success-700">
                            <AppIcon name="bag" size="sm" />
                        </span>
                        <div>
                            <h2 class="text-sm font-bold text-ink">Ringkasan pesanan</h2>
                            <p class="text-xs text-muted">{{ itemCount }} item</p>
                        </div>
                    </div>
                    <button type="button" class="text-xs font-bold text-brand-600 underline" @click="step = 1">Ubah</button>
                </div>

                <ul v-if="cartItems.length" class="mt-3 divide-y divide-line">
                    <li v-for="item in cartItems" :key="item.id" class="flex items-start justify-between gap-3 py-2.5">
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-ink">{{ item.name }}</p>
                            <p class="text-xs text-muted">{{ item.quantity }} × {{ formatCurrency(item.price) }}</p>
                            <p v-if="item.notes" class="mt-0.5 text-xs italic text-muted">{{ item.notes }}</p>
                        </div>
                        <p class="shrink-0 text-sm font-bold text-ink">{{ formatCurrency(item.price * item.quantity) }}</p>
                    </li>
                </ul>
                <p v-else class="mt-3 rounded-xl bg-canvas p-3 text-sm text-muted">Tanpa pesanan. Antrean tetap dapat dibuat.</p>

                <label class="merchant-label mt-3">
                    Catatan pesanan
                    <textarea v-model="form.order_notes" class="merchant-input min-h-20 resize-y" maxlength="1000" placeholder="Contoh: tanpa sambal" />
                    <FieldError :errors="errors.order_notes" />
                </label>

                <div class="mt-3 flex items-center justify-between border-t border-line pt-3">
                    <span class="text-sm text-muted">Total</span>
                    <span class="text-xl font-extrabold tracking-tight text-ink">{{ formatCurrency(cartTotal) }}</span>
                </div>
            </section>

            <div class="grid grid-cols-2 gap-2">
                <button type="button" class="merchant-btn-secondary" :disabled="saving" @click="step = 1">
                    <AppIcon name="arrow-left" size="sm" />
                    Kembali
                </button>
                <button type="submit" class="merchant-btn-primary" :disabled="saving || !form.customer_name" :aria-busy="saving">
                    <span v-if="saving" class="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" />
                    <AppIcon v-else name="plus" size="sm" :stroke-width="2.2" />
                    {{ saving ? 'Menyimpan...' : cartItems.length ? 'PESAN & ANTRI' : 'AMBIL ANTREAN' }}
                </button>
            </div>
        </form>
    </section>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import { createManualQueue, errorMessage, listProducts, loadProfile } from '../api';
import AppIcon from '../components/AppIcon.vue';
import FieldError from '../components/FieldError.vue';
import { formatCurrency } from '../queueDisplay';
import { useToast } from '../toast';

const router = useRouter();
const toast = useToast();
const step = ref(1);
const profileLoading = ref(true);
const orderingEnabled = ref(false);
const products = ref([]);
const productsLoading = ref(false);
const productsError = ref('');
const search = ref('');
const cart = reactive({});
const form = reactive({ customer_name: '', customer_phone: '', queue_notes: '', order_notes: '' });
const errors = ref({});
const error = ref('');
const saving = ref(false);
const submissionKey = ref(uuid());

const filteredProducts = computed(() => {
    const term = search.value.trim().toLowerCase();
    if (!term) return products.value;

    return products.value.filter((product) => [product.name, product.category].filter(Boolean).some((value) => String(value).toLowerCase().includes(term)));
});

const cartItems = computed(() => Object.entries(cart)
    .filter(([, value]) => value.quantity > 0)
    .map(([id, value]) => {
        const product = products.value.find((item) => item.id === Number(id));
        return product ? { ...product, quantity: value.quantity, notes: value.notes } : null;
    })
    .filter(Boolean));

const itemCount = computed(() => cartItems.value.reduce((total, item) => total + item.quantity, 0));
const cartTotal = computed(() => cartItems.value.reduce((total, item) => total + Number(item.price) * item.quantity, 0));

function increment(product) {
    if (!product.is_available) return;
    const current = cart[product.id] ?? { quantity: 0, notes: '' };
    cart[product.id] = { ...current, quantity: Math.min(99, current.quantity + 1) };
}

function decrement(product) {
    const current = cart[product.id];
    if (!current) return;

    if (current.quantity <= 1) {
        delete cart[product.id];
        return;
    }

    cart[product.id] = { ...current, quantity: current.quantity - 1 };
}

function uuid() {
    return crypto.randomUUID ? crypto.randomUUID() : ([1e7] + -1e3 + -4e3 + -8e3 + -1e11).replace(/[018]/g, (c) => (c ^ crypto.getRandomValues(new Uint8Array(1))[0] & 15 >> c / 4).toString(16));
}

async function loadProducts() {
    productsLoading.value = true;
    productsError.value = '';

    try {
        const response = await listProducts({ is_active: 1, per_page: 100 });
        products.value = response.data ?? [];
    } catch (exception) {
        productsError.value = errorMessage(exception);
        error.value = productsError.value;
    } finally {
        productsLoading.value = false;
    }
}

function validatePhone(value) {
    if (!value) return true;
    const cleaned = value.replace(/[\s\-()]/g, '');
    return /^(\+?62|0)8[1-9][0-9]{7,11}$/.test(cleaned);
}

async function submit() {
    if (saving.value) return;

    error.value = '';
    errors.value = {};

    if (!form.customer_name.trim()) {
        errors.value = { customer_name: ['Nama pelanggan wajib diisi.'] };
        return;
    }

    if (!validatePhone(form.customer_phone)) {
        errors.value = { customer_phone: ['Gunakan nomor WhatsApp Indonesia yang valid, contoh 08xxxxxxxxxx.'] };
        return;
    }

    saving.value = true;

    const items = cartItems.value.map((item) => ({
        product_id: item.id,
        quantity: item.quantity,
        ...(item.notes?.trim() ? { notes: item.notes.trim() } : {}),
    }));

    try {
        const queue = await createManualQueue({
            customer_name: form.customer_name,
            customer_phone: form.customer_phone || null,
            queue_notes: form.queue_notes || null,
            ...(orderingEnabled.value && items.length ? { order_notes: form.order_notes || null, items } : {}),
        }, submissionKey.value);

        toast.success(`Antrean ${queue.formatted_number} berhasil dibuat.`);
        await router.push(`/queues/${queue.id}`);
    } catch (exception) {
        errors.value = exception?.response?.data?.errors ?? {};
        error.value = Object.keys(errors.value).length
            ? 'Periksa kembali data yang ditandai.'
            : errorMessage(exception);
        toast.error(error.value);
    } finally {
        saving.value = false;
    }
}

watch(step, () => {
    error.value = '';
});

onMounted(async () => {
    try {
        const profile = await loadProfile();
        orderingEnabled.value = profile.ordering_mode === 'queue_and_order';
        if (orderingEnabled.value) await loadProducts();
    } catch (exception) {
        error.value = errorMessage(exception);
    } finally {
        profileLoading.value = false;
    }
});
</script>
