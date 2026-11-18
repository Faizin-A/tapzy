<template>
    <section>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="text-sm font-medium text-muted">TAPZY / Admin</p>
                <h1 class="mt-1 text-2xl font-bold text-ink">Verifikasi Pembayaran</h1>
            </div>
            <select v-model="status" class="rounded-lg border border-line px-3 py-2 text-sm" @change="load">
                <option value="">Semua</option>
                <option value="submitted">Menunggu verifikasi</option>
                <option value="approved">Disetujui</option>
                <option value="rejected">Ditolak</option>
            </select>
        </div>
        <div v-if="loading" class="mt-5 text-sm text-muted">Memuat…</div>
        <div v-else class="mt-5 divide-y rounded-xl border border-line bg-white">
            <article v-for="payment in payments" :key="payment.id" class="p-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="font-semibold text-ink">Invoice {{ payment.invoice_number }}</h2>
                        <p class="text-sm text-muted">Store #{{ payment.store_id }} · {{ payment.amount }} {{ payment.currency }} · {{ payment.status }}</p>
                        <p v-if="payment.rejection_reason" class="text-xs text-rose-700">{{ payment.rejection_reason }}</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <a v-if="payment.proof_path" :href="`/api/v1/admin/subscription-payments/${payment.id}/proof`" target="_blank" class="rounded-lg border border-line px-3 py-2 text-xs">Lihat bukti</a>
                        <button class="rounded-lg bg-brand-600 px-3 py-2 text-xs font-semibold text-white" @click="approve(payment)">Setujui</button>
                        <button class="rounded-lg border border-rose-300 px-3 py-2 text-xs text-rose-700" @click="reject(payment)">Tolak</button>
                    </div>
                </div>
            </article>
        </div>
        <p v-if="error" class="mt-4 text-sm text-rose-700">{{ error }}</p>
    </section>
</template>
<script setup>
import { onMounted, ref, watch } from 'vue';
import { approveSubscriptionPayment, errorMessage, listSubscriptionPayments, rejectSubscriptionPayment } from '../api';
const loading = ref(true); const error = ref(''); const payments = ref([]); const status = ref('submitted');
async function load() { loading.value = true; error.value = ''; try { const result = await listSubscriptionPayments({ status: status.value || undefined, per_page: 100 }); payments.value = result.data ?? []; } catch (e) { error.value = errorMessage(e); } finally { loading.value = false; } }
async function approve(payment) { if (!confirm(`Setujui pembayaran ${payment.invoice_number}?`)) return; try { await approveSubscriptionPayment(payment.id); await load(); } catch (e) { error.value = errorMessage(e); } }
async function reject(payment) { const reason = prompt('Alasan penolakan:'); if (!reason) return; try { await rejectSubscriptionPayment(payment.id, { reason }); await load(); } catch (e) { error.value = errorMessage(e); } }
watch(status, load);
onMounted(load);
</script>
