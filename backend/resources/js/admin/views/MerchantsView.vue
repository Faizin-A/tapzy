<template>
    <section>
        <div class="flex flex-wrap items-end justify-between gap-3"><div><p class="text-sm text-muted">TAPZY / Admin</p><h1 class="mt-1 text-2xl font-bold">Akun merchant</h1></div><button class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white" @click="showCreate = !showCreate">{{ showCreate ? 'Tutup' : 'Tambah merchant' }}</button></div>
        <form v-if="showCreate" class="mt-5 grid gap-4 rounded-xl border bg-white p-5 sm:grid-cols-2" @submit.prevent="create">
            <label class="text-sm">Nama lengkap<input v-model.trim="form.name" class="mt-1 w-full rounded-lg border p-2" required maxlength="150"></label>
            <label class="text-sm">Username<input v-model.trim="form.username" class="mt-1 w-full rounded-lg border p-2" required minlength="3" maxlength="50" autocomplete="off"></label>
            <label class="text-sm">Email<input v-model.trim="form.email" type="email" class="mt-1 w-full rounded-lg border p-2" required></label>
            <label class="text-sm">Toko<select v-model.number="form.store_id" class="mt-1 w-full rounded-lg border p-2" required><option disabled value="">Pilih toko</option><option v-for="store in stores" :key="store.id" :value="store.id">{{ store.name }} · #{{ store.id }}</option></select></label>
            <label class="text-sm">Password awal<input v-model="form.password" type="password" class="mt-1 w-full rounded-lg border p-2" minlength="12" required autocomplete="new-password"></label>
            <label class="text-sm">Ulangi password<input v-model="form.password_confirmation" type="password" class="mt-1 w-full rounded-lg border p-2" required autocomplete="new-password"></label>
            <label class="flex items-center gap-2 text-sm sm:col-span-2"><input v-model="form.is_primary" type="checkbox"> Jadikan primary merchant untuk toko ini</label>
            <p v-if="formError" role="alert" class="rounded bg-rose-50 p-3 text-sm text-rose-700 sm:col-span-2">{{ formError }}</p>
            <div class="flex gap-2 sm:col-span-2"><button class="rounded-lg bg-brand-600 px-4 py-2 text-sm text-white" :disabled="saving">{{ saving ? 'Menyimpan…' : 'Buat akun' }}</button><p class="self-center text-xs text-muted">Password tidak ditampilkan kembali setelah disimpan.</p></div>
        </form>
        <div v-if="!loading && storesWithoutPrimary.length" role="status" class="mt-5 rounded-xl border border-warning-300 bg-warning-50 p-4 text-sm text-warning-800">
            <p class="font-semibold">Toko belum memiliki primary merchant</p>
            <p class="mt-1">Pilih merchant aktif dengan tombol “Jadikan primary”. Peringatan masa berlaku tidak dapat dikirim sebelum primary merchant ditetapkan.</p>
            <p class="mt-2">{{ storesWithoutPrimary.map((store) => `${store.name} (#${store.id})`).join(', ') }}</p>
        </div>
        <div class="mt-5 flex flex-wrap gap-3"><input v-model="search" class="min-w-48 flex-1 rounded-lg border p-2 text-sm" placeholder="Cari nama, username, email" @keyup.enter="load"><select v-model="status" class="rounded-lg border p-2 text-sm"><option value="active">Aktif</option><option value="archived">Diarsipkan</option><option value="all">Semua</option></select><button class="rounded-lg border px-4 py-2 text-sm" @click="load">Cari</button></div>
        <p v-if="error" role="alert" class="mt-4 rounded bg-rose-50 p-3 text-sm text-rose-700">{{ error }}</p>
        <div v-if="loading" class="mt-5 rounded-xl bg-white p-8 text-center text-muted">Memuat merchant…</div>
        <div v-else-if="merchants.length === 0" class="mt-5 rounded-xl bg-white p-8 text-center text-muted">Belum ada merchant untuk filter ini.</div>
        <div v-else class="mt-5 divide-y rounded-xl border bg-white">
            <article v-for="merchant in merchants" :key="merchant.id" class="space-y-3 p-4">
                <div class="flex flex-wrap items-start justify-between gap-3"><div><h2 class="font-semibold">{{ merchant.name }} <span v-if="merchant.is_primary" class="rounded-full bg-info-100 px-2 py-1 text-xs text-info-900">Primary</span></h2><p class="text-sm text-muted">@{{ merchant.username }} · {{ merchant.email }}</p><p class="text-xs text-muted">{{ merchant.store_name ?? `Toko #${merchant.store_id}` }} · {{ merchant.is_active ? 'Aktif' : 'Diarsipkan' }}</p></div>
                    <div class="flex flex-wrap gap-2"><button v-if="merchant.is_active" class="rounded border px-3 py-2 text-xs" @click="beginEdit(merchant)">Edit</button><button v-if="merchant.is_active && !merchant.is_primary" class="rounded border px-3 py-2 text-xs" :disabled="busyId === merchant.id" @click="primary(merchant)">Jadikan primary</button><button class="rounded border px-3 py-2 text-xs" :disabled="busyId === merchant.id" @click="toggle(merchant)">{{ merchant.is_active ? 'Arsipkan' : 'Aktifkan' }}</button><button v-if="merchant.is_active" class="rounded border border-warning-300 px-3 py-2 text-xs" @click="beginReset(merchant)">Reset password</button><button class="rounded border border-rose-300 px-3 py-2 text-xs text-rose-700" :disabled="busyId === merchant.id" @click="remove(merchant)">Hapus permanen</button></div>
                </div>
                <form v-if="editingId === merchant.id" class="grid gap-3 rounded-lg bg-canvas p-3 sm:grid-cols-2" @submit.prevent="saveEdit(merchant)"><label class="text-sm">Nama<input v-model.trim="editForm.name" class="mt-1 w-full rounded border p-2"></label><label class="text-sm">Username<input v-model.trim="editForm.username" class="mt-1 w-full rounded border p-2"></label><label class="text-sm">Email<input v-model.trim="editForm.email" type="email" class="mt-1 w-full rounded border p-2"></label><label class="text-sm">Toko<select v-model.number="editForm.store_id" class="mt-1 w-full rounded border p-2"><option v-for="store in stores" :key="store.id" :value="store.id">{{ store.name }}</option></select></label><label class="flex items-center gap-2 text-sm"><input v-model="editForm.is_primary" type="checkbox"> Primary merchant</label><div class="flex gap-2"><button class="rounded bg-brand-600 px-3 py-2 text-sm text-white" :disabled="saving">Simpan</button><button type="button" class="rounded border px-3 py-2 text-sm" @click="editingId = null">Batal</button></div></form>
                <form v-if="resetId === merchant.id" class="grid gap-3 rounded-lg bg-warning-50 p-3 sm:grid-cols-3" @submit.prevent="resetPassword(merchant)"><label class="text-sm">Password baru<input v-model="resetForm.password" class="mt-1 w-full rounded border p-2" type="password" minlength="12" required autocomplete="new-password"></label><label class="text-sm">Ulangi password<input v-model="resetForm.password_confirmation" class="mt-1 w-full rounded border p-2" type="password" required autocomplete="new-password"></label><div class="flex items-end gap-2"><button class="rounded bg-warning-700 px-3 py-2 text-sm text-white" :disabled="saving">Reset password</button><button type="button" class="rounded border px-3 py-2 text-sm" @click="resetId = null">Batal</button></div></form>
            </article>
        </div>
    </section>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { createMerchant, errorMessage, listMerchants, listStores, permanentlyDeleteMerchant, resetMerchantPassword, setPrimaryMerchant, updateMerchant, updateMerchantStatus } from '../api';

const stores = ref([]); const merchants = ref([]); const loading = ref(true); const saving = ref(false); const error = ref(''); const formError = ref(''); const showCreate = ref(false); const search = ref(''); const status = ref('active'); const busyId = ref(null); const editingId = ref(null); const resetId = ref(null);
const fresh = () => ({ name: '', username: '', email: '', password: '', password_confirmation: '', store_id: '', is_primary: false });
const form = reactive(fresh()); const editForm = reactive({ name: '', username: '', email: '', store_id: null, is_primary: false }); const resetForm = reactive({ password: '', password_confirmation: '' });
const storesWithoutPrimary = computed(() => stores.value.filter((store) => store.has_primary_merchant === false));

async function load() { loading.value = true; error.value = ''; try { const [a, b] = await Promise.all([listStores({ per_page: 100 }), listMerchants({ search: search.value || undefined, status: status.value, per_page: 100 })]); stores.value = a.data ?? []; merchants.value = b.data ?? []; } catch (e) { error.value = errorMessage(e); } finally { loading.value = false; } }
async function create() { saving.value = true; formError.value = ''; try { await createMerchant({ ...form }); Object.assign(form, fresh()); showCreate.value = false; await load(); } catch (e) { formError.value = errorMessage(e); } finally { saving.value = false; } }
function beginEdit(m) { editingId.value = m.id; Object.assign(editForm, { name: m.name, username: m.username, email: m.email, store_id: m.store_id, is_primary: m.is_primary }); }
async function saveEdit(m) { saving.value = true; error.value = ''; try { const updated = await updateMerchant(m.id, { ...editForm }); merchants.value = merchants.value.map((x) => x.id === updated.id ? updated : x); editingId.value = null; await load(); } catch (e) { error.value = errorMessage(e); } finally { saving.value = false; } }
async function primary(m) { busyId.value = m.id; try { await setPrimaryMerchant(m.id); await load(); } catch (e) { error.value = errorMessage(e); } finally { busyId.value = null; } }
async function toggle(m) { const active = !m.is_active; if (!window.confirm(`${active ? 'Aktifkan' : 'Arsipkan'} akun ${m.username}?`)) return; busyId.value = m.id; try { await updateMerchantStatus(m.id, active); await load(); } catch (e) { error.value = errorMessage(e); } finally { busyId.value = null; } }
function beginReset(m) { resetId.value = m.id; resetForm.password = ''; resetForm.password_confirmation = ''; }
async function resetPassword(m) { if (!window.confirm(`Reset password ${m.username}? Sesi merchant saat ini akan dicabut.`)) return; saving.value = true; try { const result = await resetMerchantPassword(m.id, { ...resetForm }); window.alert(result.message); resetId.value = null; resetForm.password = ''; resetForm.password_confirmation = ''; } catch (e) { error.value = errorMessage(e); } finally { saving.value = false; } }
async function remove(m) { if (!window.confirm(`Hapus permanen ${m.username}? Akun yang memiliki histori atau notifikasi hanya dapat diarsipkan.`)) return; busyId.value = m.id; try { await permanentlyDeleteMerchant(m.id); await load(); } catch (e) { error.value = errorMessage(e); } finally { busyId.value = null; } }
watch(status, load); onMounted(load);
</script>
