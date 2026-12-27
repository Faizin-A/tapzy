<template>
    <section>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="text-sm font-medium text-muted">TAPZY / Admin</p>
                <h1 class="mt-1 text-2xl font-bold text-ink">Verifikasi Pembayaran</h1>
                <p class="mt-1 text-sm text-muted">Setujui pembayaran untuk memulai periode subscription baru.</p>
            </div>
            <select v-model="status" class="rounded-lg border border-line px-3 py-2 text-sm" @change="load">
                <option value="">Semua</option>
                <option value="submitted">Menunggu verifikasi</option>
                <option value="pending">Belum upload bukti</option>
                <option value="approved">Disetujui</option>
                <option value="rejected">Ditolak</option>
                <option value="cancelled">Dibatalkan</option>
            </select>
        </div>

        <div class="mt-5 flex flex-wrap gap-2">
            <input v-model.trim="search" placeholder="Cari invoice / toko…" class="min-w-56 rounded-lg border border-line px-3 py-2 text-sm" @keyup.enter="load" />
            <button class="rounded-lg border border-line bg-white px-3 py-2 text-sm" @click="load">Cari</button>
        </div>

        <p v-if="error" class="mt-4 rounded-lg bg-rose-50 p-3 text-sm text-rose-700">{{ error }}</p>
        <div v-if="loading" class="mt-5 text-sm text-muted">Memuat…</div>
        <div v-else class="mt-5 divide-y rounded-xl border border-line bg-white">
            <article v-for="payment in payments" :key="payment.id" class="p-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="font-semibold text-ink">Invoice {{ payment.invoice_number }}</h2>
                        <p class="text-sm text-muted">{{ payment.store?.name ?? `Store #${payment.store_id}` }} · {{ formatCurrency(payment.amount, payment.currency) }} · {{ periodLabel(payment.billing_period) }}</p>
                        <p class="text-xs text-muted">Status: <strong class="text-ink">{{ statusLabel(payment.status) }}</strong> · Dibuat {{ formatDate(payment.created_at) }}</p>
                        <p v-if="payment.submitted_at" class="text-xs text-muted">Bukti dikirim {{ formatDate(payment.submitted_at) }}</p>
                        <p v-if="payment.rejection_reason" class="text-xs text-rose-700">{{ payment.rejection_reason }}</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <a v-if="payment.proof_path" :href="`/api/v1/admin/subscription-payments/${payment.id}/proof`" target="_blank" class="rounded-lg border border-line px-3 py-2 text-xs">Lihat bukti</a>
                        <button v-if="payment.status === 'submitted'" class="rounded-lg bg-brand-600 px-3 py-2 text-xs font-semibold text-white" :disabled="busyId === payment.id" @click="approve(payment)">{{ busyId === payment.id ? 'Memproses…' : 'Setujui' }}</button>
                        <button v-if="payment.status === 'submitted' || payment.status === 'pending'" class="rounded-lg border border-rose-300 px-3 py-2 text-xs text-rose-700" :disabled="busyId === payment.id" @click="reject(payment)">Tolak</button>
                    </div>
                </div>
            </article>
            <div v-if="!payments.length" class="p-6 text-sm text-muted">Belum ada pembayaran sesuai filter.</div>
        </div>
    </section>
</template>
<script setup>
import { onMounted, ref } from 'vue';
import { approveSubscriptionPayment, errorMessage, listSubscriptionPayments, rejectSubscriptionPayment } from '../api';

const loading = ref(true);
const error = ref('');
const payments = ref([]);
const status = ref('submitted');
const search = ref('');
const busyId = ref(null);

function statusLabel(value) {
    return ({ pending: 'Belum upload bukti', submitted: 'Menunggu verifikasi', approved: 'Disetujui', rejected: 'Ditolak', cancelled: 'Dibatalkan' })[value] ?? value;
}

function periodLabel(value) {
    return value === 'yearly' ? 'Tahunan' : 'Bulanan';
}

function formatDate(value) {
    return value ? new Date(value).toLocaleString('id-ID') : '—';
}

function formatCurrency(value, currency = 'IDR') {
    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: currency || 'IDR', maximumFractionDigits: 0 }).format(Number(value) || 0);
}

async function load() {
    loading.value = true;
    error.value = '';
    try {
        const result = await listSubscriptionPayments({ status: status.value || undefined, search: search.value || undefined, per_page: 100 });
        payments.value = result.data ?? [];
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        loading.value = false;
    }
}

async function approve(payment) {
    if (!confirm(`Setujui pembayaran ${payment.invoice_number}? Periode subscription akan dimulai sekarang dan menggantikan periode aktif.`)) return;
    busyId.value = payment.id;
    error.value = '';
    try {
        await approveSubscriptionPayment(payment.id);
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        busyId.value = null;
    }
}

async function reject(payment) {
    const reason = prompt('Alasan penolakan:');
    if (!reason) return;
    busyId.value = payment.id;
    error.value = '';
    try {
        await rejectSubscriptionPayment(payment.id, { reason });
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        busyId.value = null;
    }
}

onMounted(load);
</script>
