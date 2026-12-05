<template>
    <section>
        <div class="mb-4">
            <p class="merchant-eyebrow">Langganan</p>
            <h1 class="merchant-page-title mt-1">Subscription TAPZY</h1>
        </div>

        <p v-if="error" role="alert" class="mb-3 rounded-2xl border border-brand-200 bg-brand-50 p-3 text-sm text-brand-700">{{ error }}</p>

        <section class="merchant-card p-4 sm:p-5">
            <h2 class="text-base font-extrabold text-ink">Status subscription</h2>
            <p v-if="loading" class="mt-2 text-sm text-muted">Memuat…</p>
            <template v-else>
                <p class="mt-2 text-sm text-muted">Masa berlaku toko: <strong class="text-ink">{{ formatDate(store?.expires_at) }}</strong></p>
                <p class="text-sm text-muted">Status subscription: <strong class="text-ink">{{ subscription?.status ?? 'Belum memiliki subscription' }}</strong></p>
                <p class="text-sm text-muted">Paket: {{ subscription?.plan?.name ?? (subscription ? 'Trial' : 'Belum ada') }}</p>
                <p v-if="subscription" class="text-sm text-muted">Mulai subscription: {{ formatDate(subscription.current_period_start) }}</p>
                <p v-if="subscription" class="text-sm text-muted">Berakhir subscription: {{ formatDate(subscription.current_period_end || subscription.trial_ends_at) }}</p>
                <p v-if="subscription" class="text-sm text-muted">Sisa masa subscription: {{ remaining(subscription) }}</p>
                <p class="text-sm text-muted">Dapat beroperasi: {{ canOperate ? 'Ya' : 'Tidak' }}</p>
                <p v-if="!subscription" class="mt-2 text-sm text-warning-800">Toko belum memiliki subscription. Mulai trial untuk mengaktifkan operasional sesuai kebijakan TAPZY.</p>
                <button v-if="!subscription" type="button" class="merchant-btn-secondary mt-3" @click="startTrial">Mulai trial 7 hari</button>
            </template>
        </section>

        <section class="mt-4 merchant-card p-4 sm:p-5">
            <h2 class="text-base font-extrabold text-ink">Pilih paket</h2>
            <div class="mt-3 space-y-3">
                <article v-for="plan in plans" :key="plan.id" class="rounded-2xl border border-line bg-canvas p-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h3 class="font-bold text-ink">{{ plan.name }}</h3>
                            <p class="text-sm text-muted">{{ plan.billing_period }} · {{ plan.price_amount }} {{ plan.currency }}</p>
                        </div>
                        <button type="button" class="merchant-btn-primary" @click="selectPlan(plan)">Pilih</button>
                    </div>
                </article>
            </div>
        </section>

        <section v-if="selectedPlan" class="mt-4 merchant-card p-4 sm:p-5">
            <h2 class="text-base font-extrabold text-ink">Buat payment request</h2>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <label class="merchant-label">Periode
                    <select v-model="paymentForm.billing_period" class="merchant-input">
                        <option value="monthly">Bulanan</option>
                        <option value="yearly">Tahunan</option>
                    </select>
                </label>
            </div>
            <button type="button" class="merchant-btn-primary mt-3" :disabled="creating" @click="createPayment">
                {{ creating ? 'Membuat…' : 'Buat invoice' }}
            </button>
            <p v-if="payment" class="mt-3 text-sm text-muted">Invoice: {{ payment.invoice_number }} · Status: {{ payment.status }}</p>
        </section>

        <section v-if="payment" class="mt-4 merchant-card p-4 sm:p-5">
            <h2 class="text-base font-extrabold text-ink">Upload bukti pembayaran</h2>
            <input ref="proofInput" type="file" accept="image/*,application/pdf" class="mt-3 block w-full text-sm" />
            <button type="button" class="merchant-btn-primary mt-3" :disabled="uploading" @click="uploadProof">
                {{ uploading ? 'Mengunggah…' : 'Upload bukti' }}
            </button>
        </section>

        <section class="mt-4 merchant-card p-4 sm:p-5">
            <h2 class="text-base font-extrabold text-ink">Riwayat pembayaran</h2>
            <div v-if="payments.length === 0" class="mt-2 text-sm text-muted">Belum ada pembayaran.</div>
            <div v-else class="mt-3 divide-y divide-line">
                <article v-for="item in payments" :key="item.id" class="py-3">
                    <p class="text-sm font-bold text-ink">{{ item.invoice_number }} · {{ item.status }}</p>
                    <p class="text-xs text-muted">{{ item.amount }} {{ item.currency }} · {{ item.rejection_reason || '—' }}</p>
                </article>
            </div>
        </section>
    </section>
</template>
<script setup>
import { onMounted, ref } from 'vue';
import { createSubscriptionPayment, errorMessage, listSubscriptionPayments, listSubscriptionPlans, loadSubscription, startSubscriptionTrial, uploadSubscriptionProof } from '../api';
import AppIcon from '../components/AppIcon.vue';
const loading = ref(true);
const error = ref('');
const subscription = ref(null);
const store = ref(null);
const canOperate = ref(false);
const plans = ref([]);
const selectedPlan = ref(null);
const payment = ref(null);
const payments = ref([]);
const creating = ref(false);
const uploading = ref(false);
const proofInput = ref(null);
const paymentForm = ref({ billing_period: 'monthly', idempotency_key: crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) });

async function load() {
    loading.value = true;
    error.value = '';
    try {
        const result = await loadSubscription();
        store.value = result.store;
        subscription.value = result.subscription;
        canOperate.value = result.can_operate;
        plans.value = await listSubscriptionPlans();
        const paymentResult = await listSubscriptionPayments({ per_page: 50 });
        payments.value = paymentResult.data ?? [];
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        loading.value = false;
    }
}

function selectPlan(plan) {
    selectedPlan.value = plan;
    payment.value = null;
    paymentForm.value.idempotency_key = crypto.randomUUID ? crypto.randomUUID() : String(Date.now());
}

async function createPayment() {
    if (!selectedPlan.value) return;
    creating.value = true;
    error.value = '';
    try {
        payment.value = await createSubscriptionPayment({
            plan_id: selectedPlan.value.id,
            billing_period: paymentForm.value.billing_period,
            idempotency_key: paymentForm.value.idempotency_key,
        });
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        creating.value = false;
    }
}

async function uploadProof() {
    if (!payment.value || !proofInput.value?.files?.[0]) return;
    uploading.value = true;
    error.value = '';
    try {
        const formData = new FormData();
        formData.append('proof', proofInput.value.files[0]);
        payment.value = await uploadSubscriptionProof(payment.value.id, formData);
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        uploading.value = false;
    }
}

async function startTrial() {
    try {
        await startSubscriptionTrial();
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    }
}

function formatDate(value) {
    return value ? new Date(value).toLocaleString('id-ID') : '—';
}

function remaining(item) {
    const end = item.current_period_end || item.trial_ends_at;
    if (!end) return 'Tidak ditentukan';
    const days = Math.ceil((new Date(end).getTime() - Date.now()) / 86400000);
    return days > 0 ? `${days} hari` : 'Sudah berakhir';
}

onMounted(load);
</script>
