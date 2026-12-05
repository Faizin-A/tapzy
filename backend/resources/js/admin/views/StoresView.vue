<template>
    <section>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div><p class="text-sm font-medium text-muted">TAPZY / Admin</p><h1 class="mt-1 text-2xl font-bold">Manajemen toko</h1></div>
            <button class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white" @click="showForm = !showForm">{{ showForm ? 'Tutup form' : 'Tambah toko' }}</button>
        </div>

        <form v-if="showForm" class="mt-5 grid gap-4 rounded-xl border border-line bg-white p-5 shadow-sm sm:grid-cols-2" @submit.prevent="submit">
            <label class="text-sm font-medium">Nama toko<input v-model.trim="form.name" class="mt-1 block w-full rounded-lg border border-line px-3 py-2 font-normal outline-none focus:border-brand-500" required maxlength="150"></label>
            <label class="text-sm font-medium">Slug<input v-model.trim="form.slug" class="mt-1 block w-full rounded-lg border border-line px-3 py-2 font-normal outline-none focus:border-brand-500" :required="Boolean(editingId)" maxlength="150"><span v-if="formErrors.slug" class="mt-1 block text-xs text-rose-600">{{ formErrors.slug[0] }}</span><span v-else-if="!editingId" class="mt-1 block text-xs font-normal text-muted">Opsional saat membuat toko; dapat diubah kemudian.</span></label>
            <label class="text-sm font-medium">Telepon<input v-model.trim="form.phone" class="mt-1 block w-full rounded-lg border border-line px-3 py-2 font-normal outline-none focus:border-brand-500" maxlength="30"></label>
            <label class="text-sm font-medium">Alamat<input v-model.trim="form.address" class="mt-1 block w-full rounded-lg border border-line px-3 py-2 font-normal outline-none focus:border-brand-500" maxlength="1000"></label>
            <label class="text-sm font-medium">Google Maps URL<input v-model.trim="form.google_maps_url" class="mt-1 block w-full rounded-lg border border-line px-3 py-2 font-normal outline-none focus:border-brand-500" type="url" maxlength="255"></label>
            <label class="text-sm font-medium">Prefix antrean<input v-model.trim="form.queue_prefix" class="mt-1 block w-full rounded-lg border border-line px-3 py-2 font-normal outline-none focus:border-brand-500" required maxlength="5"></label>
            <label class="text-sm font-medium">Rata-rata layanan (menit)<input v-model.number="form.avg_service_time" class="mt-1 block w-full rounded-lg border border-line px-3 py-2 font-normal outline-none focus:border-brand-500" type="number" min="1" max="240" required></label>
            <label class="text-sm font-medium">Mode pemesanan<select v-model="form.ordering_mode" class="mt-1 block w-full rounded-lg border border-line px-3 py-2 font-normal outline-none focus:border-brand-500"><option value="queue_and_order">Antrean dan pesanan</option><option value="queue_only">Antrean saja</option></select></label>
            <label class="text-sm font-medium">Berlaku sampai<input v-model="form.expires_at" class="mt-1 block w-full rounded-lg border border-line px-3 py-2 font-normal outline-none focus:border-brand-500" type="date" required><span v-if="formErrors.expires_at" class="mt-1 block text-xs text-rose-600">{{ formErrors.expires_at[0] }}</span></label>
            <label class="text-sm font-medium sm:col-span-2">Deskripsi<textarea v-model.trim="form.description" class="mt-1 block w-full rounded-lg border border-line px-3 py-2 font-normal outline-none focus:border-brand-500" rows="2" maxlength="5000"></textarea></label>
            <p v-if="formError" role="alert" class="rounded-lg bg-rose-50 p-3 text-sm text-rose-700 sm:col-span-2">{{ formError }}</p>
            <div class="flex gap-2 sm:col-span-2"><button class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white disabled:opacity-60" :disabled="saving">{{ saving ? 'Menyimpan…' : editingId ? 'Simpan perubahan' : 'Simpan toko' }}</button><button type="button" class="rounded-lg border px-4 py-2 text-sm" @click="resetForm">Batal</button></div>
        </form>

        <p v-if="error" role="alert" class="mt-5 rounded-lg bg-rose-50 p-3 text-sm text-rose-700">{{ error }}</p>
        <div class="mt-5 overflow-hidden rounded-xl border border-line bg-white shadow-sm">
            <div class="flex flex-wrap gap-3 border-b border-line p-4">
                <input v-model="search" class="min-w-48 flex-1 rounded-lg border border-line px-3 py-2 text-sm" placeholder="Cari nama atau slug" @keyup.enter="load">
                <select v-model="activeFilter" class="rounded-lg border border-line px-3 py-2 text-sm"><option value="">Semua status</option><option value="true">Aktif</option><option value="false">Nonaktif</option></select>
                <button class="rounded-lg border border-line px-4 py-2 text-sm" @click="load">Cari</button>
            </div>
            <div v-if="loading" class="p-8 text-center text-sm text-muted">Memuat daftar toko…</div>
            <div v-else-if="stores.length === 0" class="p-8 text-center text-sm text-muted">Toko tidak ditemukan.</div>
            <div v-else class="divide-y divide-stone-100">
                <article v-for="store in stores" :key="store.id" class="flex flex-wrap items-center justify-between gap-4 p-4 sm:px-5">
                    <div class="min-w-48"><h2 class="font-semibold text-ink">{{ store.name }}</h2><p class="mt-1 font-mono text-xs font-bold text-brand-700">{{ store.store_code }}</p><p class="mt-1 text-xs text-muted">/{{ store.slug }} · ID {{ store.id }}</p><p class="mt-1 text-xs text-muted">Masa berlaku toko: {{ store.expires_at ? formatDate(store.expires_at) : 'Tidak ada tanggal berakhir' }}</p><p class="mt-1 text-xs text-muted">Subscription: <strong class="text-ink">{{ store.subscription?.status === 'trialing' ? 'Trial aktif' : store.subscription?.status ?? (store.primary_merchant_activation_status === 'pending_activation' ? 'Menunggu aktivasi merchant' : 'Belum memiliki subscription') }}</strong><span v-if="store.subscription?.plan?.name"> · {{ store.subscription.plan.name }}</span></p><p v-if="store.subscription" class="mt-1 text-xs text-muted">Periode: {{ formatDate(store.subscription.current_period_start) }} sampai {{ formatDate(store.subscription.current_period_end || store.subscription.trial_ends_at) }}</p></div>
                    <div class="flex flex-wrap items-center gap-2"><span class="rounded-full px-2.5 py-1 text-xs font-medium" :class="store.is_active ? 'bg-success-50 text-success-800' : 'bg-canvas text-muted'">{{ store.is_active ? 'Aktif' : 'Nonaktif' }}</span><button v-if="!store.subscription && store.primary_merchant_activation_status !== 'pending_activation'" class="rounded-lg border border-brand-300 px-3 py-2 text-xs font-medium text-brand-700" :disabled="busyId === store.id" @click="trial(store)">Mulai trial</button><button class="rounded-lg border border-line px-3 py-2 text-xs font-medium" @click="edit(store)">Detail / edit</button><button class="rounded-lg border border-line px-3 py-2 text-xs font-medium" :disabled="busyId === store.id" @click="toggle(store)">{{ busyId === store.id ? 'Memproses…' : store.is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button><button class="rounded-lg border border-warning-400 px-3 py-2 text-xs font-medium text-warning-800" :disabled="busyId === store.id" @click="warn(store)">Peringatkan merchant</button><button class="rounded-lg border border-line px-3 py-2 text-xs font-medium" :disabled="busyId === store.id" @click="archive(store)">Arsipkan</button><button class="rounded-lg border border-rose-300 px-3 py-2 text-xs font-medium text-rose-700" :disabled="busyId === store.id" @click="forceDelete(store)">Hapus permanen</button></div>
                </article>
            </div>
            <div v-if="meta.total > stores.length" class="border-t border-line p-4 text-center text-xs text-muted">Menampilkan {{ stores.length }} dari {{ meta.total }} toko. Gunakan pencarian untuk menemukan toko lain.</div>
        </div>
    </section>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import { archiveStore, createStore, errorMessage, getStore, listStores, permanentlyDeleteStore, sendExpiryWarning, startTrial, updateStore, updateStoreExpiry, updateStoreStatus } from '../api';
import { emptyStoreForm } from '../storeForm';

const emptyForm = emptyStoreForm;
const form = reactive(emptyForm());
const showForm = ref(false);
const saving = ref(false);
const formError = ref('');
const formErrors = ref({});
const error = ref('');
const loading = ref(true);
const stores = ref([]);
const meta = ref({ total: 0 });
const search = ref('');
const activeFilter = ref('');
const busyId = ref(null);
const editingId = ref(null);

async function load() {
    loading.value = true;
    error.value = '';
    try {
        const result = await listStores({ search: search.value || undefined, is_active: activeFilter.value === '' ? undefined : activeFilter.value === 'true', per_page: 100 });
        stores.value = result.data ?? [];
        meta.value = result.meta ?? { total: stores.value.length };
    } catch (failure) { error.value = errorMessage(failure); }
    finally { loading.value = false; }
}

function resetForm() {
    Object.assign(form, emptyForm());
    formError.value = '';
    formErrors.value = {};
    showForm.value = false;
    editingId.value = null;
}

async function submit() {
    saving.value = true;
    formError.value = '';
    formErrors.value = {};
    try {
        if (editingId.value) {
            const current = stores.value.find((item) => item.id === editingId.value);
            const priorExpiry = current?.expires_at ? new Date(current.expires_at).toISOString().slice(0, 10) : '';
            const payload = { ...form };
            delete payload.expires_at;
            await updateStore(editingId.value, payload);
            if (form.expires_at !== priorExpiry) await updateStoreExpiry(editingId.value, form.expires_at);
        } else {
            const payload = { ...form, is_active: true };
            if (!payload.slug) delete payload.slug;
            await createStore(payload);
        }
        resetForm();
        await load();
    } catch (failure) { formErrors.value = failure?.response?.data?.errors ?? {}; formError.value = errorMessage(failure); }
    finally { saving.value = false; }
}

async function edit(store) {
    try {
        const details = await getStore(store.id);
        editingId.value = store.id;
        Object.assign(form, {
            name: details.name, slug: details.slug, phone: details.phone ?? '', address: details.address ?? '',
            google_maps_url: details.google_maps_url ?? '', description: details.description ?? '',
            avg_service_time: details.avg_service_time, queue_prefix: details.queue_prefix,
            ordering_mode: details.ordering_mode, expires_at: details.expires_at ? new Date(details.expires_at).toISOString().slice(0, 10) : '',
        });
        showForm.value = true;
        window.scrollTo({ top: 0, behavior: 'smooth' });
    } catch (failure) { error.value = errorMessage(failure); }
}

async function warn(store) {
    if (!window.confirm(`Simpan peringatan masa berlaku untuk merchant utama ${store.name}? Maksimal 30 hari sebelum berakhir.`)) return;
    busyId.value = store.id;
    try { const result = await sendExpiryWarning(store.id); window.alert(result.message); }
    catch (failure) { error.value = errorMessage(failure); }
    finally { busyId.value = null; }
}

async function archive(store) {
    if (!window.confirm(`Arsipkan ${store.name}? Data historis tetap disimpan dan akses toko akan berhenti.`)) return;
    busyId.value = store.id;
    try { await archiveStore(store.id); await load(); }
    catch (failure) { error.value = errorMessage(failure); }
    finally { busyId.value = null; }
}

async function forceDelete(store) {
    if (!window.confirm(`Hapus permanen ${store.name}? Tindakan ini hanya berhasil jika toko tidak memiliki merchant, produk, kartu, antrean, atau order.`)) return;
    busyId.value = store.id;
    try { await permanentlyDeleteStore(store.id); await load(); }
    catch (failure) { error.value = errorMessage(failure); }
    finally { busyId.value = null; }
}

async function toggle(store) {
    const next = !store.is_active;
    const prompt = next
        ? `Aktifkan toko ${store.name}?`
        : `Nonaktifkan toko ${store.name}? Pelanggan tidak dapat menggunakan layanannya selama toko nonaktif.`;
    if (!window.confirm(prompt)) return;
    busyId.value = store.id;
    error.value = '';
    try {
        const updated = await updateStoreStatus(store.id, next);
        stores.value = stores.value.map((item) => item.id === store.id ? updated : item);
    } catch (failure) { error.value = errorMessage(failure); }
    finally { busyId.value = null; }
}

async function trial(store) {
    if (!window.confirm(`Mulai trial subscription untuk ${store.name}?`)) return;
    busyId.value = store.id;
    error.value = '';
    try { await startTrial(store.id); await load(); }
    catch (failure) { error.value = errorMessage(failure); }
    finally { busyId.value = null; }
}

function formatDate(value) { return new Date(value).toLocaleDateString('id-ID'); }
onMounted(load);
</script>
