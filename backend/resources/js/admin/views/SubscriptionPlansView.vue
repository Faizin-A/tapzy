<template>
    <section>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="text-sm font-medium text-muted">TAPZY / Admin</p>
                <h1 class="mt-1 text-2xl font-bold text-ink">Paket Subscription</h1>
                <p class="mt-1 text-sm text-muted">Harga bulanan dan tahunan disimpan terpisah. Perubahan harga hanya berlaku untuk invoice berikutnya.</p>
            </div>
            <button class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white" @click="openCreate">{{ editingId ? 'Tambah paket' : showForm ? 'Tutup' : 'Tambah paket' }}</button>
        </div>

        <form v-if="showForm" class="mt-5 grid gap-4 rounded-xl border border-line bg-white p-5 shadow-card sm:grid-cols-2" @submit.prevent="save">
            <label class="text-sm font-medium">Kode<input v-model.trim="form.code" class="mt-1 w-full rounded-lg border border-line px-3 py-2" required></label>
            <label class="text-sm font-medium">Nama<input v-model.trim="form.name" class="mt-1 w-full rounded-lg border border-line px-3 py-2" required></label>
            <label class="text-sm font-medium">Harga bulanan<input v-model.number="form.price_monthly" type="number" min="1" step="0.01" class="mt-1 w-full rounded-lg border border-line px-3 py-2" required></label>
            <label class="text-sm font-medium">Harga tahunan<input v-model.number="form.price_yearly" type="number" min="1" step="0.01" class="mt-1 w-full rounded-lg border border-line px-3 py-2" required></label>
            <label class="text-sm font-medium">Mata uang<input v-model.trim="form.currency" maxlength="3" class="mt-1 w-full rounded-lg border border-line px-3 py-2" required></label>
            <label class="text-sm font-medium">Urutan<input v-model.number="form.sort_order" type="number" min="0" class="mt-1 w-full rounded-lg border border-line px-3 py-2"></label>
            <label class="text-sm font-medium sm:col-span-2">Deskripsi<textarea v-model.trim="form.description" class="mt-1 w-full rounded-lg border border-line px-3 py-2" rows="2"></textarea></label>
            <label class="text-sm font-medium sm:col-span-2">Limits (JSON array, opsional)<textarea v-model.trim="limitsText" class="mt-1 w-full rounded-lg border border-line px-3 py-2 font-mono text-xs" rows="3" placeholder='[{"limit_key":"max_products","limit_value":50}]'></textarea></label>
            <label class="flex items-center gap-2 text-sm font-medium"><input v-model="form.is_active" type="checkbox" /> Paket aktif</label>
            <div class="flex gap-2 sm:col-span-2">
                <button class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white" :disabled="saving">{{ saving ? 'Menyimpan…' : editingId ? 'Simpan perubahan' : 'Simpan paket' }}</button>
                <button type="button" class="rounded-lg border border-line px-4 py-2 text-sm" @click="resetForm">Batal</button>
            </div>
            <p v-if="error" class="text-sm text-rose-700 sm:col-span-2">{{ error }}</p>
        </form>

        <p v-if="error && !showForm" class="mt-4 rounded-lg bg-rose-50 p-3 text-sm text-rose-700">{{ error }}</p>
        <div v-if="loading" class="mt-5 text-sm text-muted">Memuat…</div>
        <div v-else class="mt-5 divide-y rounded-xl border border-line bg-white">
            <article v-for="plan in plans" :key="plan.id" class="p-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="font-semibold text-ink">{{ plan.name }} <span class="text-xs text-muted">({{ plan.code }})</span> <span class="rounded-full px-2 py-0.5 text-xs" :class="plan.is_active ? 'bg-success-50 text-success-800' : 'bg-canvas text-muted'">{{ plan.is_active ? 'Aktif' : 'Nonaktif' }}</span></h2>
                        <p class="text-sm text-muted">Bulanan: {{ formatCurrency(plan.price_monthly, plan.currency) }} · Tahunan: {{ formatCurrency(plan.price_yearly, plan.currency) }}</p>
                        <p v-if="plan.description" class="text-xs text-muted">{{ plan.description }}</p>
                        <p v-if="plan.limits?.length" class="mt-1 text-xs text-muted">Limits: {{ plan.limits.map((item) => `${item.limit_key}=${item.limit_value ?? '∞'}`).join(', ') }}</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button class="rounded-lg border border-line px-3 py-2 text-xs" @click="edit(plan)">Edit</button>
                        <button v-if="plan.is_active" class="rounded-lg border border-warning-400 px-3 py-2 text-xs text-warning-800" @click="deactivate(plan)">Nonaktifkan</button>
                        <button v-else class="rounded-lg border border-brand-300 px-3 py-2 text-xs text-brand-700" @click="activate(plan)">Aktifkan</button>
                    </div>
                </div>
            </article>
            <div v-if="!plans.length" class="p-6 text-sm text-muted">Belum ada paket.</div>
        </div>
    </section>
</template>
<script setup>
import { onMounted, reactive, ref } from 'vue';
import { createSubscriptionPlan, deleteSubscriptionPlan, errorMessage, listSubscriptionPlans, updateSubscriptionPlan } from '../api';

const loading = ref(true);
const saving = ref(false);
const error = ref('');
const showForm = ref(false);
const editingId = ref(null);
const plans = ref([]);
const limitsText = ref('');
const form = reactive({ code: '', name: '', description: '', price_monthly: 0, price_yearly: 0, currency: 'IDR', is_active: true, sort_order: 0 });

function formatCurrency(value, currency = 'IDR') {
    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: currency || 'IDR', maximumFractionDigits: 0 }).format(Number(value) || 0);
}

function resetForm() {
    editingId.value = null;
    showForm.value = false;
    limitsText.value = '';
    Object.assign(form, { code: '', name: '', description: '', price_monthly: 0, price_yearly: 0, currency: 'IDR', is_active: true, sort_order: 0 });
}

function openCreate() {
    resetForm();
    showForm.value = true;
}

function edit(plan) {
    editingId.value = plan.id;
    Object.assign(form, {
        code: plan.code,
        name: plan.name,
        description: plan.description ?? '',
        price_monthly: Number(plan.price_monthly) || 0,
        price_yearly: Number(plan.price_yearly) || 0,
        currency: plan.currency ?? 'IDR',
        is_active: Boolean(plan.is_active),
        sort_order: Number(plan.sort_order) || 0,
    });
    limitsText.value = JSON.stringify(plan.limits ?? [], null, 2);
    showForm.value = true;
    error.value = '';
}

async function load() {
    loading.value = true;
    error.value = '';
    try {
        plans.value = await listSubscriptionPlans();
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        loading.value = false;
    }
}

async function save() {
    saving.value = true;
    error.value = '';
    try {
        const payload = { ...form };
        if (limitsText.value.trim()) {
            const limits = JSON.parse(limitsText.value);
            if (!Array.isArray(limits)) throw new Error('Limits harus berupa array JSON.');
            payload.limits = limits;
        } else {
            payload.limits = [];
        }

        if (editingId.value) {
            await updateSubscriptionPlan(editingId.value, payload);
        } else {
            await createSubscriptionPlan(payload);
        }
        resetForm();
        await load();
    } catch (e) {
        error.value = e instanceof SyntaxError ? 'Format JSON limits tidak valid.' : e.message === 'Limits harus berupa array JSON.' ? e.message : errorMessage(e);
    } finally {
        saving.value = false;
    }
}

async function deactivate(plan) {
    if (!confirm(`Nonaktifkan paket ${plan.name}? Riwayat subscription dan invoice tetap tersimpan.`)) return;
    try {
        await deleteSubscriptionPlan(plan.id);
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    }
}

async function activate(plan) {
    try {
        await updateSubscriptionPlan(plan.id, { is_active: true });
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    }
}

onMounted(load);
</script>
