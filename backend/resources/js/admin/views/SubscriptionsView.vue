<template>
    <section>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="text-sm font-medium text-muted">TAPZY / Admin</p>
                <h1 class="mt-1 text-2xl font-bold text-ink">Subscription</h1>
                <p class="mt-1 text-sm text-muted">Kelola trial, perpanjangan, suspend, dan aktivasi manual.</p>
            </div>
            <button class="rounded-lg border border-line bg-white px-4 py-2 text-sm font-semibold" @click="showActivate = !showActivate">{{ showActivate ? 'Tutup form' : 'Aktivasi manual' }}</button>
        </div>

        <form v-if="showActivate" class="mt-5 grid gap-3 rounded-xl border border-line bg-white p-5 shadow-card sm:grid-cols-2" @submit.prevent="activate">
            <label class="text-sm font-medium">ID toko<input v-model.number="activateForm.store_id" type="number" min="1" class="mt-1 w-full rounded-lg border border-line px-3 py-2" required></label>
            <label class="text-sm font-medium">Paket<select v-model.number="activateForm.plan_id" class="mt-1 w-full rounded-lg border border-line px-3 py-2" required><option disabled value="">Pilih paket</option><option v-for="plan in plans" :key="plan.id" :value="plan.id">{{ plan.name }} ({{ plan.code }})</option></select></label>
            <label class="text-sm font-medium">Periode<select v-model="activateForm.billing_period" class="mt-1 w-full rounded-lg border border-line px-3 py-2"><option value="monthly">Bulanan</option><option value="yearly">Tahunan</option></select></label>
            <label class="text-sm font-medium">Alasan<input v-model.trim="activateForm.reason" class="mt-1 w-full rounded-lg border border-line px-3 py-2" required></label>
            <div class="sm:col-span-2"><button class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white" :disabled="saving">{{ saving ? 'Menyimpan…' : 'Aktifkan subscription' }}</button></div>
            <p class="text-xs text-muted sm:col-span-2">Aktivasi manual adalah pemberian akses tercatat. Tidak membuat invoice dan tidak mengubah aturan masa berlaku toko.</p>
        </form>

        <div class="mt-5 flex flex-wrap gap-2">
            <input v-model.trim="search" placeholder="Cari nama toko…" class="min-w-56 rounded-lg border border-line px-3 py-2 text-sm" @keyup.enter="load" />
            <select v-model="status" class="rounded-lg border border-line px-3 py-2 text-sm" @change="load">
                <option value="">Semua status</option>
                <option value="trialing">Trial</option>
                <option value="active">Aktif</option>
                <option value="suspended">Suspended</option>
                <option value="expired">Berakhir</option>
                <option value="cancelled">Dibatalkan</option>
            </select>
            <label class="flex items-center gap-2 rounded-lg border border-line bg-white px-3 py-2 text-sm"><input v-model="currentOnly" type="checkbox" @change="load" /> Hanya current</label>
            <button class="rounded-lg border border-line bg-white px-3 py-2 text-sm" @click="load">Muat ulang</button>
        </div>

        <p v-if="error" class="mt-4 rounded-lg bg-rose-50 p-3 text-sm text-rose-700">{{ error }}</p>
        <div v-if="loading" class="mt-5 text-sm text-muted">Memuat…</div>
        <div v-else-if="subscriptions.length" class="mt-5 divide-y rounded-xl border border-line bg-white">
            <article v-for="item in subscriptions" :key="item.id" class="p-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="font-semibold text-ink">{{ item.store?.name ?? `Store #${item.store_id}` }} <span class="rounded-full bg-canvas px-2 py-0.5 text-xs font-medium text-muted">{{ statusLabel(item.status) }}</span></h2>
                        <p class="text-sm text-muted">Paket: {{ item.plan?.name ?? 'Trial' }}<template v-if="periodLabel(item)"> · {{ periodLabel(item) }}</template></p>
                        <p class="text-sm text-muted">Periode: {{ formatDate(item.current_period_start) }} – {{ formatDate(item.current_period_end || item.trial_ends_at) }}</p>
                        <p class="text-xs" :class="item.is_current ? 'text-success-700' : 'text-muted'">{{ item.is_current ? 'Subscription current' : 'Riwayat' }}</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button v-if="item.status === 'trialing' || item.status === 'active'" class="rounded-lg border border-line px-3 py-2 text-xs" @click="extend(item)">Perpanjang</button>
                        <button v-if="item.status === 'trialing' || item.status === 'active'" class="rounded-lg border border-warning-400 px-3 py-2 text-xs text-warning-800" @click="suspend(item)">Hentikan / suspend</button>
                        <button v-if="item.status === 'suspended'" class="rounded-lg border border-brand-300 px-3 py-2 text-xs text-brand-700" @click="reactivate(item)">Aktifkan sisa periode</button>
                    </div>
                </div>
            </article>
        </div>
        <div v-else class="mt-5 rounded-xl border border-line bg-white p-6 text-sm text-muted">Belum ada subscription sesuai filter.</div>
    </section>
</template>
<script setup>
import { onMounted, reactive, ref } from 'vue';
import { activateSubscription, errorMessage, extendSubscription, listSubscriptionPlans, listSubscriptions, reactivateSubscription, suspendSubscription } from '../api';

const loading = ref(true);
const saving = ref(false);
const error = ref('');
const subscriptions = ref([]);
const plans = ref([]);
const search = ref('');
const status = ref('');
const currentOnly = ref(false);
const showActivate = ref(false);
const activateForm = reactive({ store_id: '', plan_id: '', billing_period: 'monthly', reason: '' });

function statusLabel(value) {
    return ({ trialing: 'Trial', active: 'Aktif', suspended: 'Suspended', expired: 'Berakhir', cancelled: 'Dibatalkan' })[value] ?? value;
}

function periodLabel(item) {
    const period = item?.payments?.[0]?.billing_period;
    if (period === 'yearly') return 'Tahunan';
    if (period === 'monthly') return 'Bulanan';
    return null;
}

function formatDate(value) {
    return value ? new Date(value).toLocaleString('id-ID') : '—';
}

async function load() {
    loading.value = true;
    error.value = '';
    try {
        const result = await listSubscriptions({ per_page: 100, search: search.value || undefined, status: status.value || undefined, current_only: currentOnly.value ? 1 : undefined });
        subscriptions.value = result.data ?? [];
        plans.value = await listSubscriptionPlans();
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        loading.value = false;
    }
}

async function extend(item) {
    const days = Number(prompt('Perpanjang berapa hari?', '30'));
    if (!days || days < 1) return;
    const reason = prompt('Alasan perpanjangan:');
    if (!reason) return;
    try {
        await extendSubscription(item.id, { days, reason });
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    }
}

async function suspend(item) {
    const reason = prompt('Alasan menghentikan / suspend subscription:');
    if (!reason) return;
    try {
        await suspendSubscription(item.id, { reason });
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    }
}

async function reactivate(item) {
    try {
        await reactivateSubscription(item.id);
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    }
}

async function activate() {
    saving.value = true;
    error.value = '';
    try {
        await activateSubscription(activateForm.store_id, {
            plan_id: activateForm.plan_id,
            billing_period: activateForm.billing_period,
            reason: activateForm.reason,
        });
        activateForm.reason = '';
        showActivate.value = false;
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        saving.value = false;
    }
}

onMounted(load);
</script>
