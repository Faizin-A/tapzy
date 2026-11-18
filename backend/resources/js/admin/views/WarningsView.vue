<template>
    <section><p class="text-sm text-muted">TAPZY / Admin</p><h1 class="mt-1 text-2xl font-bold">Riwayat peringatan masa berlaku</h1><p class="mt-2 text-sm text-muted">Peringatan tersimpan untuk primary merchant. Pengiriman tersedia dalam 30 hari sebelum kedaluwarsa.</p>
        <p v-if="error" role="alert" class="mt-4 rounded bg-rose-50 p-3 text-sm text-rose-700">{{ error }}</p><div v-if="loading" class="mt-5 rounded-xl bg-white p-8 text-center text-muted">Memuat riwayat…</div><div v-else-if="rows.length === 0" class="mt-5 rounded-xl bg-white p-8 text-center text-muted">Belum ada peringatan tersimpan.</div><div v-else class="mt-5 divide-y rounded-xl border bg-white"><article v-for="item in rows" :key="item.id" class="p-4"><div class="flex flex-wrap justify-between gap-2"><h2 class="font-semibold">{{ item.store_name }} — {{ item.title }}</h2><span class="text-xs text-muted">{{ format(item.sent_at) }}</span></div><p class="mt-1 text-sm">{{ item.body }}</p><p class="mt-2 text-xs text-muted">Penerima: {{ item.recipient?.name ?? 'Akun dihapus' }} ({{ item.recipient?.username ?? '—' }}) · {{ item.is_read ? `Dibaca ${format(item.read_at)}` : 'Belum dibaca' }}</p></article></div>
    </section>
</template>
<script setup>
import { onMounted, ref } from 'vue';
import { errorMessage, listExpiryWarningHistory } from '../api';
const rows = ref([]); const loading = ref(true); const error = ref('');
async function load() { try { rows.value = (await listExpiryWarningHistory({ per_page: 100 })).data ?? []; } catch (e) { error.value = errorMessage(e); } finally { loading.value = false; } }
function format(value) { return value ? new Date(value).toLocaleString('id-ID') : '—'; }
onMounted(load);
</script>
