<template>
    <section>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="text-sm font-medium text-muted">TAPZY / Admin</p>
                <h1 class="mt-1 text-2xl font-bold text-ink">Subscription</h1>
            </div>
        </div>
        <div v-if="loading" class="mt-5 text-sm text-muted">Memuat…</div>
        <div v-else-if="subscriptions.length" class="mt-5 divide-y rounded-xl border border-line bg-white">
            <article v-for="item in subscriptions" :key="item.id" class="p-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="font-semibold text-ink">{{ item.store?.name ?? `Store #${item.store_id}` }} · {{ item.status }}</h2>
                        <p class="text-sm text-muted">Paket: {{ item.plan?.name ?? 'Trial' }}</p>
                        <p class="text-sm text-muted">Periode: {{ formatDate(item.current_period_start) }} sampai {{ formatDate(item.current_period_end || item.trial_ends_at) }}</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button class="rounded-lg border border-line px-3 py-2 text-xs" @click="extend(item)">Perpanjang 30 hari</button>
                        <button class="rounded-lg border border-rose-300 px-3 py-2 text-xs text-rose-700" @click="suspend(item)">Suspend</button>
                        <button class="rounded-lg border border-line px-3 py-2 text-xs" @click="reactivate(item)">Aktifkan</button>
                    </div>
                </div>
            </article>
        </div>
        <div v-else class="mt-5 rounded-xl border border-line bg-white p-6 text-sm text-muted">Belum ada subscription. Gunakan tombol Mulai trial pada menu Manajemen toko untuk membuat trial sesuai kebijakan.</div>
        <p v-if="error" class="mt-4 text-sm text-rose-700">{{ error }}</p>
    </section>
</template>
<script setup>
import { onMounted, ref } from 'vue';
import { errorMessage, extendSubscription, listSubscriptions, reactivateSubscription, suspendSubscription } from '../api';
const loading = ref(true); const error = ref(''); const subscriptions = ref([]);
function formatDate(value) { return value ? new Date(value).toLocaleString('id-ID') : '—'; }
async function load() { loading.value = true; error.value = ''; try { const result = await listSubscriptions({ per_page: 100 }); subscriptions.value = result.data ?? []; } catch (e) { error.value = errorMessage(e); } finally { loading.value = false; } }
async function extend(item) { const reason = prompt('Alasan perpanjangan:'); if (reason === null) return; try { await extendSubscription(item.id, { days: 30, reason }); await load(); } catch (e) { error.value = errorMessage(e); } }
async function suspend(item) { const reason = prompt('Alasan suspend:'); if (!reason) return; try { await suspendSubscription(item.id, { reason }); await load(); } catch (e) { error.value = errorMessage(e); } }
async function reactivate(item) { try { await reactivateSubscription(item.id); await load(); } catch (e) { error.value = errorMessage(e); } }
onMounted(load);
</script>
