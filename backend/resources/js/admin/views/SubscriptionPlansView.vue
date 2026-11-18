<template>
    <section>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="text-sm font-medium text-muted">TAPZY / Admin</p>
                <h1 class="mt-1 text-2xl font-bold text-ink">Paket Subscription</h1>
            </div>
            <button class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white" @click="showForm = !showForm">{{ showForm ? 'Tutup' : 'Tambah paket' }}</button>
        </div>
        <form v-if="showForm" class="mt-5 grid gap-4 rounded-xl border border-line bg-white p-5 shadow-card sm:grid-cols-2" @submit.prevent="create">
            <label class="text-sm font-medium">Kode<input v-model.trim="form.code" class="mt-1 w-full rounded-lg border border-line px-3 py-2" required></label>
            <label class="text-sm font-medium">Nama<input v-model.trim="form.name" class="mt-1 w-full rounded-lg border border-line px-3 py-2" required></label>
            <label class="text-sm font-medium">Periode<select v-model="form.billing_period" class="mt-1 w-full rounded-lg border border-line px-3 py-2"><option value="monthly">Bulanan</option><option value="yearly">Tahunan</option></select></label>
            <label class="text-sm font-medium">Harga<input v-model.number="form.price_amount" type="number" min="0" step="0.01" class="mt-1 w-full rounded-lg border border-line px-3 py-2" required></label>
            <label class="text-sm font-medium sm:col-span-2">Deskripsi<textarea v-model.trim="form.description" class="mt-1 w-full rounded-lg border border-line px-3 py-2" rows="2"></textarea></label>
            <div class="sm:col-span-2"><button class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white" :disabled="saving">{{ saving ? 'Menyimpan…' : 'Simpan paket' }}</button></div>
            <p v-if="error" class="text-sm text-rose-700 sm:col-span-2">{{ error }}</p>
        </form>
        <div v-if="loading" class="mt-5 text-sm text-muted">Memuat…</div>
        <div v-else class="mt-5 divide-y rounded-xl border border-line bg-white">
            <article v-for="plan in plans" :key="plan.id" class="p-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="font-semibold text-ink">{{ plan.name }} <span class="text-xs text-muted">({{ plan.code }})</span></h2>
                        <p class="text-sm text-muted">{{ plan.billing_period }} · {{ plan.price_amount }} {{ plan.currency }} · {{ plan.is_active ? 'Aktif' : 'Nonaktif' }}</p>
                    </div>
                    <button class="rounded-lg border border-line px-3 py-2 text-xs" @click="deactivate(plan)" :disabled="!plan.is_active">Nonaktifkan</button>
                </div>
            </article>
        </div>
    </section>
</template>
<script setup>
import { onMounted, reactive, ref } from 'vue';
import { createSubscriptionPlan, deleteSubscriptionPlan, errorMessage, listSubscriptionPlans } from '../api';
const loading = ref(true); const saving = ref(false); const error = ref(''); const showForm = ref(false); const plans = ref([]);
const form = reactive({ code: '', name: '', description: '', billing_period: 'monthly', price_amount: 0, currency: 'IDR', is_active: true, sort_order: 0 });
async function load() { loading.value = true; error.value = ''; try { plans.value = await listSubscriptionPlans(); } catch (e) { error.value = errorMessage(e); } finally { loading.value = false; } }
async function create() { saving.value = true; error.value = ''; try { await createSubscriptionPlan({ ...form }); showForm.value = false; await load(); } catch (e) { error.value = errorMessage(e); } finally { saving.value = false; } }
async function deactivate(plan) { if (!confirm(`Nonaktifkan paket ${plan.name}?`)) return; try { await deleteSubscriptionPlan(plan.id); await load(); } catch (e) { error.value = errorMessage(e); } }
onMounted(load);
</script>
