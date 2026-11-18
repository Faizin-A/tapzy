<template>
    <section>
        <div class="mb-5">
            <p class="merchant-eyebrow">Akhiri sesi & lihat hasil</p>
            <h1 class="merchant-page-title mt-1">Reset & rekap harian</h1>
            <p class="mt-1 text-sm leading-6 text-muted">Reset membuat sesi baru. Antrean yang masih aktif akan dibatalkan sesuai aturan backend.</p>
        </div>

        <p v-if="error" role="alert" class="mb-3 rounded-2xl border border-brand-200 bg-brand-50 p-3 text-sm text-brand-700">
            {{ error }}
            <button type="button" class="ml-1 font-bold underline" @click="loadReport">Coba lagi</button>
        </p>

        <section class="rounded-[1.5rem] border border-brand-200 bg-gradient-to-br from-brand-50 to-white p-4 shadow-card sm:p-5">
            <div class="flex items-start gap-3">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-brand-600 text-white">
                    <AppIcon name="reset" size="md" />
                </span>
                <div class="min-w-0">
                    <h2 class="text-base font-extrabold text-ink">Reset antrean hari ini</h2>
                    <p class="mt-1 text-sm leading-6 text-muted">
                        Sesi aktif akan ditutup, antrean yang belum selesai dibatalkan, lalu sesi baru dibuat dengan nomor mulai dari 1.
                    </p>
                </div>
            </div>
            <div class="mt-4 grid gap-2 sm:grid-cols-2">
                <button
                    type="button"
                    class="merchant-btn-primary w-full bg-brand-600 hover:bg-brand-700"
                    :disabled="!hasActiveSession || resetting"
                    @click="confirmOpen = true"
                >
                    <AppIcon name="reset" size="sm" />
                    RESET SESI
                </button>
                <RouterLink to="/queues" class="merchant-btn-secondary w-full">Kembali ke daftar</RouterLink>
            </div>
            <p v-if="!hasActiveSession" class="mt-2 text-xs text-brand-700">Tidak ada sesi aktif. Buka sesi melalui tombol Sesi di header.</p>
        </section>

        <section class="mt-5 rounded-[1.5rem] border border-line bg-white p-4 shadow-card sm:p-5">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p class="merchant-eyebrow">Rekap</p>
                    <h2 class="mt-0.5 text-lg font-extrabold tracking-tight text-ink">Ringkasan periode</h2>
                    <p class="mt-1 text-sm text-muted">{{ periodLabel }} · {{ report?.session_count ?? 0 }} sesi</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button
                        type="button"
                        class="merchant-btn-primary px-3 py-2 text-xs bg-brand-600 hover:bg-brand-700"
                        :disabled="downloadingXlsx"
                        @click="downloadXlsx"
                    >
                        <AppIcon name="download" size="sm" />
                        {{ downloadingXlsx ? 'Mengunduh…' : 'Unduh Excel (.xlsx)' }}
                    </button>
                    <button
                        type="button"
                        class="merchant-btn-secondary px-3 py-2 text-xs"
                        :disabled="downloading"
                        @click="downloadCsv"
                    >
                        <AppIcon name="download" size="sm" />
                        {{ downloading ? 'Mengunduh…' : 'Unduh CSV' }}
                    </button>
                </div>
            </div>

            <div class="mt-4 flex flex-wrap gap-2">
                <button type="button" class="rounded-xl border border-line bg-canvas px-3 py-2 text-xs font-bold text-ink transition hover:bg-brand-50" @click="setRange(1, 0)">Hari ini</button>
                <button type="button" class="rounded-xl border border-line bg-canvas px-3 py-2 text-xs font-bold text-ink transition hover:bg-brand-50" @click="setRange(1, 1)">Kemarin</button>
                <button type="button" class="rounded-xl border border-line bg-canvas px-3 py-2 text-xs font-bold text-ink transition hover:bg-brand-50" @click="setRange(7, 0)">7 hari</button>
                <button type="button" class="rounded-xl border border-line bg-canvas px-3 py-2 text-xs font-bold text-ink transition hover:bg-brand-50" @click="setRange(30, 0)">30 hari</button>
            </div>

            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <label class="block">
                    <span class="text-xs font-bold uppercase tracking-wide text-muted">Tanggal mulai</span>
                    <input v-model="startDate" type="date" :max="today" class="mt-1 w-full rounded-xl border border-line bg-white px-3 py-2 text-sm font-semibold text-ink shadow-card" @change="loadReport">
                </label>
                <label class="block">
                    <span class="text-xs font-bold uppercase tracking-wide text-muted">Tanggal akhir</span>
                    <input v-model="endDate" type="date" :max="today" :min="startDate" class="mt-1 w-full rounded-xl border border-line bg-white px-3 py-2 text-sm font-semibold text-ink shadow-card" @change="loadReport">
                </label>
            </div>

            <label class="block max-w-xs">
                <span class="text-xs font-bold uppercase tracking-wide text-muted">Delimiter CSV</span>
                <select v-model="csvDelimiter" class="mt-1 w-full rounded-xl border border-line bg-white px-3 py-2 text-sm font-semibold text-ink shadow-card">
                    <option value="semicolon">Titik koma (;) - Excel Indonesia</option>
                    <option value="comma">Koma (,) - CSV standar</option>
                </select>
            </label>

            <div v-if="reportLoading" class="mt-4 grid grid-cols-2 gap-2.5 sm:grid-cols-4" aria-label="Memuat rekap">
                <div v-for="index in 6" :key="index" class="merchant-card h-24 merchant-skeleton" />
            </div>

            <template v-else-if="report">
                <div class="mt-4 grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-4">
                    <div class="merchant-card p-3.5">
                        <p class="text-[0.625rem] font-bold uppercase tracking-wide text-muted">Total antrean</p>
                        <p class="mt-1 text-2xl font-extrabold tracking-tight text-ink">{{ report.total_queues }}</p>
                    </div>
                    <div class="merchant-card p-3.5">
                        <p class="text-[0.625rem] font-bold uppercase tracking-wide text-success-700">Selesai</p>
                        <p class="mt-1 text-2xl font-extrabold tracking-tight text-success-700">{{ report.completed_queues }}</p>
                    </div>
                    <div class="merchant-card p-3.5">
                        <p class="text-[0.625rem] font-bold uppercase tracking-wide text-rose-700">Dibatalkan</p>
                        <p class="mt-1 text-2xl font-extrabold tracking-tight text-rose-700">{{ report.cancelled_queues }}</p>
                    </div>
                    <div class="merchant-card p-3.5">
                        <p class="text-[0.625rem] font-bold uppercase tracking-wide text-warning-700">Dilewati</p>
                        <p class="mt-1 text-2xl font-extrabold tracking-tight text-warning-700">{{ report.skipped_queues }}</p>
                    </div>
                    <div class="merchant-card p-3.5">
                        <p class="text-[0.625rem] font-bold uppercase tracking-wide text-info-700">Masih aktif</p>
                        <p class="mt-1 text-2xl font-extrabold tracking-tight text-info-700">{{ report.active_queues }}</p>
                    </div>
                    <div class="merchant-card p-3.5">
                        <p class="text-[0.625rem] font-bold uppercase tracking-wide text-brand-700">Pendapatan</p>
                        <p class="mt-1 text-xl font-extrabold tracking-tight text-brand-700">{{ formatCurrency(report.revenue) }}</p>
                        <p class="mt-0.5 text-[0.625rem] text-muted">{{ report.completed_orders }} order completed</p>
                    </div>
                </div>

                <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                    <p class="text-xs text-muted">{{ report.active_queues }} antrean masih aktif · {{ report.completed_orders }} transaksi completed</p>
                </div>

                <div v-if="!report.details.length" class="mt-3 merchant-card px-5 py-8 text-center">
                    <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-canvas text-muted">
                        <AppIcon name="receipt" size="lg" />
                    </span>
                    <p class="mt-3 text-sm font-semibold text-ink">Belum ada antrean pada periode ini.</p>
                </div>
                <div v-else class="mt-3 overflow-hidden merchant-card">
                    <div class="divide-y divide-line">
                        <article v-for="detail in report.details" :key="detail.id" class="flex items-start gap-3 p-3.5">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-canvas text-xs font-extrabold text-muted">
                                {{ shortNumber(detail.formatted_number) }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="text-sm font-bold text-ink">{{ detail.formatted_number }}</p>
                                    <span class="rounded-full px-2 py-0.5 text-[0.625rem] font-bold ring-1 ring-inset" :class="queueStatusClass(detail.status)">
                                        {{ queueStatusLabel(detail.status) }}
                                    </span>
                                </div>
                                <p class="truncate text-xs text-muted">{{ detail.customer_name || 'Pelanggan tanpa nama' }} · {{ detail.customer_phone || 'tanpa WhatsApp' }}</p>
                                <p v-if="detail.has_order" class="mt-1 text-xs text-muted">
                                    {{ itemSummary(detail) }} · {{ detail.item_count }} item · {{ formatCurrency(detail.order_total) }}
                                </p>
                                <p v-else class="mt-1 text-xs text-muted">Tanpa pesanan menu</p>
                            </div>
                            <p class="shrink-0 text-xs text-muted">{{ formatTime(detail.created_at) }}</p>
                        </article>
                    </div>
                </div>
            </template>
        </section>

        <ConfirmDialog
            :open="confirmOpen"
            title="Reset sesi antrean?"
            message="Sesi aktif akan ditutup dan semua antrean yang masih aktif akan dibatalkan. Tindakan ini tidak dapat dibatalkan."
            confirm-label="YA, RESET"
            cancel-label="TIDAK"
            :busy="resetting"
            @cancel="confirmOpen = false"
            @confirm="resetSession"
        />
    </section>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { RouterLink } from 'vue-router';
import {
    dailyReportExportUrl,
    downloadDailyReport,
    downloadDailyReportXlsx,
    errorMessage,
    loadDailyReport,
    resetQueueSession,
} from '../api';
import AppIcon from '../components/AppIcon.vue';
import ConfirmDialog from '../components/ConfirmDialog.vue';
import { useMerchantContext } from '../composables/useMerchantContext';
import { formatCurrency, queueStatusClass, queueStatusLabel } from '../queueDisplay';
import { useToast } from '../toast';

const { hasActiveSession, refresh, notifySessionChanged } = useMerchantContext();
const toast = useToast();
const today = new Date().toLocaleDateString('en-CA');
const startDate = ref(today);
const endDate = ref(today);
const report = ref(null);
const reportLoading = ref(true);
const error = ref('');
const confirmOpen = ref(false);
const resetting = ref(false);
const downloading = ref(false);
const downloadingXlsx = ref(false);
const csvDelimiter = ref('semicolon');

const periodLabel = computed(() => {
    const start = formatDate(startDate.value);
    const end = formatDate(endDate.value);
    return startDate.value === endDate.value ? start : `${start} - ${end}`;
});

const reportParams = computed(() => ({
    start_date: startDate.value,
    end_date: endDate.value,
}));

async function loadReport() {
    reportLoading.value = true;
    error.value = '';

    try {
        report.value = await loadDailyReport(reportParams.value);
    } catch (exception) {
        error.value = errorMessage(exception);
    } finally {
        reportLoading.value = false;
    }
}

async function downloadCsv() {
    if (downloading.value) return;

    downloading.value = true;
    error.value = '';

    try {
        const blob = await downloadDailyReport({ ...reportParams.value, delimiter: csvDelimiter.value });
        const url = URL.createObjectURL(blob);
        const anchor = document.createElement('a');
        anchor.href = url;
        anchor.download = startDate.value === endDate.value
            ? `rekap-tapzy-${startDate.value}.csv`
            : `rekap-tapzy-${startDate.value}_sd_${endDate.value}.csv`;
        document.body.appendChild(anchor);
        anchor.click();
        anchor.remove();
        URL.revokeObjectURL(url);
        toast.success('CSV berhasil diunduh.');
    } catch (exception) {
        error.value = errorMessage(exception);
        toast.error(errorMessage(exception));
    } finally {
        downloading.value = false;
    }
}

async function downloadXlsx() {
    if (downloadingXlsx.value) return;

    downloadingXlsx.value = true;
    error.value = '';

    try {
        const blob = await downloadDailyReportXlsx(reportParams.value);
        const url = URL.createObjectURL(blob);
        const anchor = document.createElement('a');
        anchor.href = url;
        anchor.download = startDate.value === endDate.value
            ? `rekap-tapzy-${startDate.value}.xlsx`
            : `rekap-tapzy-${startDate.value}_sd_${endDate.value}.xlsx`;
        document.body.appendChild(anchor);
        anchor.click();
        anchor.remove();
        URL.revokeObjectURL(url);
        toast.success('Excel berhasil diunduh.');
    } catch (exception) {
        error.value = errorMessage(exception);
        toast.error(errorMessage(exception));
    } finally {
        downloadingXlsx.value = false;
    }
}

async function resetSession() {
    if (resetting.value) return;

    resetting.value = true;
    error.value = '';

    try {
        await resetQueueSession();
        toast.success('Sesi antrean berhasil direset.');
        confirmOpen.value = false;
        await refresh({ silent: true });
        notifySessionChanged();
        const now = new Date().toLocaleDateString('en-CA');
        startDate.value = now;
        endDate.value = now;
        await loadReport();
    } catch (exception) {
        error.value = errorMessage(exception);
        toast.error(errorMessage(exception));
    } finally {
        resetting.value = false;
    }
}

function setRange(days, offsetDays) {
    const end = new Date();
    end.setDate(end.getDate() - offsetDays);
    const start = new Date(end);
    start.setDate(end.getDate() - days + 1);
    startDate.value = start.toLocaleDateString('en-CA');
    endDate.value = end.toLocaleDateString('en-CA');
}

function shortNumber(value) {
    return String(value ?? '').split('-').pop() || '—';
}

function formatTime(value) {
    return value ? new Date(value).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) : '—';
}

function formatDate(value) {
    return value ? new Date(`${value}T00:00:00`).toLocaleDateString('id-ID') : '—';
}

function itemSummary(detail) {
    if (!Array.isArray(detail.items) || detail.items.length === 0) return '';
    return detail.items.map((item) => `${item.product_name} x${item.quantity}`).join(', ');
}

watch([startDate, endDate], () => loadReport());
onMounted(() => {
    refresh({ silent: true });
    loadReport();
});
</script>
