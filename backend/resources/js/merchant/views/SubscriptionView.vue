<template>
    <section>
        <div class="mb-4">
            <p class="merchant-eyebrow">Langganan</p>
            <h1 class="merchant-page-title mt-1">Subscription TAPZY</h1>
            <p class="mt-1 text-sm text-muted">Kelola masa aktif toko, invoice, dan bukti pembayaran.</p>
        </div>

        <p v-if="error" role="alert" class="mb-3 rounded-2xl border border-brand-200 bg-brand-50 p-3 text-sm text-brand-700">{{ error }}</p>

        <section class="merchant-card p-4 sm:p-5">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="text-base font-extrabold text-ink">Status subscription</h2>
                    <p class="mt-1 text-xs text-muted">Masa berlaku toko (expires_at) tetap dipantau terpisah dari subscription.</p>
                </div>
                <span class="rounded-full px-2.5 py-1 text-[0.625rem] font-extrabold uppercase" :class="statusClass">{{ statusLabel }}</span>
            </div>
            <p v-if="loading" class="mt-2 text-sm text-muted">Memuat…</p>
            <template v-else>
                <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                    <div><dt class="text-muted">Paket</dt><dd class="font-bold text-ink">{{ subscription?.plan?.name ?? (subscription?.status === 'trialing' ? 'Trial' : 'Belum ada') }}</dd></div>
                    <div><dt class="text-muted">Dapat beroperasi</dt><dd class="font-bold" :class="canOperate ? 'text-success-700' : 'text-rose-700'">{{ canOperate ? 'Ya' : 'Tidak' }}</dd></div>
                    <div><dt class="text-muted">Mulai periode</dt><dd class="font-semibold text-ink">{{ formatDate(subscription?.current_period_start) }}</dd></div>
                    <div><dt class="text-muted">Berakhir periode</dt><dd class="font-semibold text-ink">{{ formatDate(subscription?.current_period_end || subscription?.trial_ends_at) }}</dd></div>
                    <div><dt class="text-muted">Sisa masa aktif</dt><dd class="font-semibold text-ink">{{ subscription ? remaining(subscription) : '—' }}</dd></div>
                    <div><dt class="text-muted">Masa berlaku toko</dt><dd class="font-semibold text-ink">{{ formatDate(store?.expires_at) }}</dd></div>
                </dl>
                <p v-if="!subscription" class="mt-3 rounded-xl bg-warning-50 p-3 text-sm text-warning-900">Toko belum memiliki subscription. Operasional antrean dan pesanan akan diblokir sampai trial diaktifkan melalui aktivasi NFC atau admin, atau pembayaran disetujui.</p>
            </template>
        </section>

        <section v-if="pendingPayment" class="mt-4 merchant-card p-4 sm:p-5">
            <h2 class="text-base font-extrabold text-ink">Invoice menunggu</h2>
            <p class="mt-2 text-sm text-muted">Invoice <strong class="text-ink">{{ pendingPayment.invoice_number }}</strong> · {{ pendingPayment.status }}</p>
            <p class="text-sm text-muted">{{ formatCurrency(pendingPayment.amount, pendingPayment.currency) }} · {{ periodLabel(pendingPayment.billing_period) }}</p>
            <p class="mt-2 text-xs text-muted">Transfer sesuai nominal, lalu unggah bukti. Admin akan memverifikasi. Subscription aktif setelah pembayaran disetujui.</p>
            <input
                id="subscription-proof-file"
                ref="proofInput"
                type="file"
                accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
                class="peer sr-only"
                :disabled="uploading"
                aria-describedby="proof-file-help proof-file-error"
                @change="selectProofFile"
            />
            <label
                for="subscription-proof-file"
                class="mt-3 flex min-h-32 cursor-pointer items-center gap-4 rounded-2xl border-2 border-dashed border-brand-200 bg-brand-50/60 p-4 transition-colors hover:border-brand-400 hover:bg-brand-50 peer-focus-visible:outline-none peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500 peer-focus-visible:ring-offset-2"
            >
                <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-white text-brand-700 shadow-sm" aria-hidden="true">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5" />
                        <path d="M5 14v5a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-5" />
                    </svg>
                </span>
                <span class="min-w-0">
                    <span class="block font-bold text-ink">{{ proofFile ? 'Ganti bukti pembayaran' : 'Pilih bukti pembayaran' }}</span>
                    <span class="mt-1 block text-sm text-muted">Klik untuk memilih file atau pilih file dari perangkat</span>
                    <span id="proof-file-help" class="mt-2 block text-xs text-muted">JPG, PNG, atau PDF · Maksimal 5 MB</span>
                </span>
            </label>
            <div v-if="proofFile" class="mt-2 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line bg-canvas px-3 py-2.5" aria-live="polite">
                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold text-ink">{{ proofFile.name }}</p>
                    <p class="text-xs text-muted">{{ proofFile.sizeLabel }} · {{ proofFile.type }}</p>
                </div>
                <div class="flex shrink-0 items-center gap-2">
                    <button type="button" class="rounded-lg border border-line bg-white px-3 py-2 text-xs font-semibold text-ink hover:bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500" :disabled="uploading" @click="openProofPicker">Ganti file</button>
                    <button type="button" class="rounded-lg px-3 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500" @click="clearProofFile">Hapus</button>
                </div>
            </div>
            <p id="proof-file-error" v-if="proofFileError" role="alert" class="mt-2 text-sm text-rose-700">{{ proofFileError }}</p>
            <div class="mt-3 flex flex-wrap gap-2">
                <button type="button" class="merchant-btn-primary" :disabled="uploading || cancelling" @click="uploadProof">
                    {{ uploading ? 'Mengunggah…' : pendingPayment.proof_path ? 'Ganti bukti pembayaran' : 'Upload bukti pembayaran' }}
                </button>
                <button v-if="pendingPayment.status === 'pending'" type="button" class="merchant-btn-secondary" :disabled="uploading || cancelling" @click="cancelPendingPayment">
                    {{ cancelling ? 'Membatalkan…' : 'Batalkan invoice' }}
                </button>
            </div>
            <p v-if="pendingPayment.proof_path" class="mt-2 text-xs text-success-700">Bukti sudah diunggah. Menunggu verifikasi admin.</p>
        </section>

        <section v-if="!pendingPayment" class="mt-4 merchant-card p-4 sm:p-5">
            <h2 class="text-base font-extrabold text-ink">Pilih paket</h2>
            <p class="mt-1 text-xs text-muted">Harga bulanan dan tahunan disimpan terpisah. Invoice menyimpan harga saat dibuat.</p>
            <div class="mt-3 space-y-3">
                <article v-for="plan in plans" :key="plan.id" class="rounded-2xl border border-line bg-canvas p-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h3 class="font-bold text-ink">{{ plan.name }}</h3>
                            <p v-if="plan.description" class="text-sm text-muted">{{ plan.description }}</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button v-if="Number(plan.price_monthly) > 0" type="button" class="merchant-btn-secondary" @click="selectPlan(plan, 'monthly')">
                                Bulanan · {{ formatCurrency(plan.price_monthly, plan.currency) }}
                            </button>
                            <button v-if="Number(plan.price_yearly) > 0" type="button" class="merchant-btn-primary" @click="selectPlan(plan, 'yearly')">
                                Tahunan · {{ formatCurrency(plan.price_yearly, plan.currency) }}
                            </button>
                        </div>
                    </div>
                </article>
                <p v-if="!plans.length" class="text-sm text-muted">Belum ada paket aktif. Hubungi admin TAPZY.</p>
            </div>
        </section>

        <section v-if="selectedPlan" class="mt-4 merchant-card p-4 sm:p-5">
            <h2 class="text-base font-extrabold text-ink">Konfirmasi invoice</h2>
            <p class="mt-2 text-sm text-muted">Paket <strong class="text-ink">{{ selectedPlan.name }}</strong> · {{ periodLabel(paymentForm.billing_period) }}</p>
            <p class="text-sm text-muted">Total tagihan: <strong class="text-ink">{{ formatCurrency(selectedPrice, selectedPlan.currency) }}</strong></p>
            <div class="mt-3 flex gap-2">
                <button type="button" class="merchant-btn-primary" :disabled="creating" @click="createPayment">{{ creating ? 'Membuat…' : 'Buat invoice' }}</button>
                <button type="button" class="merchant-btn-secondary" :disabled="creating" @click="selectedPlan = null">Batal</button>
            </div>
        </section>

        <section class="mt-4 merchant-card p-4 sm:p-5">
            <h2 class="text-base font-extrabold text-ink">Riwayat subscription</h2>
            <div v-if="history.length === 0" class="mt-2 text-sm text-muted">Belum ada riwayat subscription.</div>
            <div v-else class="mt-3 divide-y divide-line">
                <article v-for="item in history" :key="item.id" class="py-3">
                    <p class="text-sm font-bold text-ink">{{ item.plan?.name ?? 'Trial' }} · {{ item.status }}</p>
                    <p class="text-xs text-muted">{{ formatDate(item.current_period_start) }} – {{ formatDate(item.current_period_end || item.trial_ends_at) }}</p>
                </article>
            </div>
        </section>

        <section class="mt-4 merchant-card p-4 sm:p-5">
            <h2 class="text-base font-extrabold text-ink">Riwayat pembayaran</h2>
            <div v-if="payments.length === 0" class="mt-2 text-sm text-muted">Belum ada pembayaran.</div>
            <div v-else class="mt-3 divide-y divide-line">
                <article v-for="item in payments" :key="item.id" class="py-3">
                    <p class="text-sm font-bold text-ink">{{ item.invoice_number }} · {{ item.status }}</p>
                    <p class="text-xs text-muted">{{ formatCurrency(item.amount, item.currency) }} · {{ periodLabel(item.billing_period) }} · {{ formatDate(item.created_at) }}</p>
                    <p v-if="item.rejection_reason" class="text-xs text-rose-700">{{ item.rejection_reason }}</p>
                </article>
            </div>
        </section>
    </section>
</template>
<script setup>
import { computed, onMounted, ref } from 'vue';
import { cancelSubscriptionPayment, createSubscriptionPayment, errorMessage, listSubscriptionPayments, listSubscriptionPlans, loadSubscription, uploadSubscriptionProof } from '../api';
import { describeProofFile, validateProofFile } from '../proofFile';

const loading = ref(true);
const error = ref('');
const subscription = ref(null);
const store = ref(null);
const canOperate = ref(false);
const history = ref([]);
const pendingPayment = ref(null);
const plans = ref([]);
const selectedPlan = ref(null);
const payments = ref([]);
const creating = ref(false);
const uploading = ref(false);
const cancelling = ref(false);
const proofInput = ref(null);
const proofFile = ref(null);
const proofFileError = ref('');
const paymentForm = ref({ billing_period: 'monthly', idempotency_key: newKey() });

const statusLabel = computed(() => {
    if (!subscription.value) return 'Belum aktif';
    return ({ trialing: 'Trial', active: 'Aktif', suspended: 'Suspended', expired: 'Berakhir', cancelled: 'Dibatalkan' })[subscription.value.status] ?? subscription.value.status;
});
const statusClass = computed(() => canOperate.value ? 'bg-success-50 text-success-700' : 'bg-warning-50 text-warning-800');
const selectedPrice = computed(() => Number(paymentForm.value.billing_period === 'yearly' ? selectedPlan.value?.price_yearly : selectedPlan.value?.price_monthly) || 0);

function newKey() {
    return globalThis.crypto?.randomUUID ? globalThis.crypto.randomUUID() : `${Date.now()}-${Math.random()}`;
}

async function load() {
    loading.value = true;
    error.value = '';
    try {
        const result = await loadSubscription();
        store.value = result.store;
        subscription.value = result.subscription;
        canOperate.value = Boolean(result.can_operate);
        history.value = result.subscription_history ?? [];
        pendingPayment.value = result.pending_payment ?? null;
        plans.value = await listSubscriptionPlans();
        const paymentResult = await listSubscriptionPayments({ per_page: 50 });
        payments.value = paymentResult.data ?? [];
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        loading.value = false;
    }
}

function selectPlan(plan, period) {
    selectedPlan.value = plan;
    paymentForm.value.billing_period = period;
    paymentForm.value.idempotency_key = newKey();
}

async function createPayment() {
    if (!selectedPlan.value) return;
    creating.value = true;
    error.value = '';
    try {
        pendingPayment.value = await createSubscriptionPayment({
            plan_id: selectedPlan.value.id,
            billing_period: paymentForm.value.billing_period,
            idempotency_key: paymentForm.value.idempotency_key,
        });
        selectedPlan.value = null;
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        creating.value = false;
    }
}

async function uploadProof() {
    if (!pendingPayment.value || !proofFile.value) {
        proofFileError.value = 'Pilih file bukti pembayaran terlebih dahulu.';
        return;
    }
    uploading.value = true;
    error.value = '';
    try {
        const formData = new FormData();
        formData.append('proof', proofInput.value.files[0]);
        pendingPayment.value = await uploadSubscriptionProof(pendingPayment.value.id, formData);
        clearProofFile();
        await load();
    } catch (e) {
        proofFileError.value = errorMessage(e);
    } finally {
        uploading.value = false;
    }
}

function selectProofFile(event) {
    const file = event.target.files?.[0];
    const validationError = validateProofFile(file);
    if (validationError) {
        proofFile.value = null;
        proofFileError.value = validationError;
        event.target.value = '';
        return;
    }

    proofFile.value = describeProofFile(file);
    proofFileError.value = '';
}

function openProofPicker() {
    proofInput.value?.click();
}

function clearProofFile() {
    proofFile.value = null;
    proofFileError.value = '';
    if (proofInput.value) proofInput.value.value = '';
}

async function cancelPendingPayment() {
    if (!pendingPayment.value || pendingPayment.value.status !== 'pending') return;
    if (!window.confirm(`Batalkan invoice ${pendingPayment.value.invoice_number}?`)) return;
    cancelling.value = true;
    error.value = '';
    try {
        await cancelSubscriptionPayment(pendingPayment.value.id);
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        cancelling.value = false;
    }
}

function formatDate(value) {
    return value ? new Date(value).toLocaleString('id-ID') : '—';
}

function formatCurrency(value, currency = 'IDR') {
    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: currency || 'IDR', maximumFractionDigits: 0 }).format(Number(value) || 0);
}

function periodLabel(value) {
    return value === 'yearly' ? 'Tahunan' : 'Bulanan';
}

function remaining(item) {
    const end = item.current_period_end || item.trial_ends_at;
    if (!end) return 'Tidak ditentukan';
    const days = Math.ceil((new Date(end).getTime() - Date.now()) / 86400000);
    return days > 0 ? `${days} hari` : 'Sudah berakhir';
}

onMounted(load);
</script>
