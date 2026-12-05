<template>
    <div class="mx-4 mt-5 overflow-hidden rounded-2xl border shadow-card sm:mx-6" :class="isCalled ? 'border-success-400 bg-success-50 ring-2 ring-success-200 ring-offset-2 ring-offset-canvas' : 'border-line bg-white'">
        <div class="border-b px-5 py-4 text-white" :class="isCalled ? 'border-success-500 bg-success-600' : 'border-line bg-ink'">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-[0.18em]" :class="isCalled ? 'text-success-100' : 'text-brand-200'">Tiket antrean</p>
                    <p class="mt-1 text-sm font-semibold text-white/80">Simpan halaman ini untuk memantau giliran.</p>
                </div>
                <span class="rounded-full px-3 py-1 text-[10px] font-extrabold uppercase tracking-wide" :class="isCalled ? 'bg-white/20 text-white' : 'bg-white/10 text-white'">{{ statusSubtext }}</span>
            </div>
            <div v-if="isCalled" class="mt-5 flex items-center justify-center gap-2 text-sm font-black uppercase tracking-[0.16em]" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" class="h-5 w-5 drop-shadow-sm" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9ZM10 21h4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M19 4.5 21 3m-16 1.5L3 3" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                <span>GILIRAN ANDA!</span>
            </div>
            <p class="mt-3 text-center text-5xl font-black tracking-[-0.045em] tabular-nums sm:text-6xl" :aria-live="isCalled ? 'assertive' : 'polite'">{{ formattedNumber }}</p>
            <p class="mt-1 text-center text-xs font-semibold tracking-wide text-white/75">Nomor Anda</p>
        </div>

        <div class="grid grid-cols-3 divide-x px-2 py-4" :class="isCalled ? 'divide-success-200 bg-success-50/60' : 'divide-line bg-white'">
            <div class="px-2 text-center">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-muted">Dilayani</p>
                <p class="mt-1 text-lg font-black tabular-nums text-ink">{{ currentlyServing }}</p>
            </div>
            <div class="px-2 text-center">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-muted">Di depan</p>
                <p class="mt-1 text-2xl font-black tabular-nums text-ink">{{ isMyTurn ? '—' : (waitingAhead ?? '—') }}</p>
            </div>
            <div class="px-2 text-center">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-muted">Estimasi</p>
                <p class="mt-1 text-2xl font-black tabular-nums text-ink">{{ isMyTurn ? '—' : estimateDisplay }}</p>
            </div>
        </div>

        <div class="mx-4 mb-4 flex items-start gap-3 rounded-xl px-4 py-3" :class="bannerClass" role="status" :aria-live="isCalled ? 'assertive' : 'polite'">
            <span class="mt-1 h-2 w-2 shrink-0 rounded-full bg-current" />
            <div class="min-w-0 flex-1">
                <p class="text-xs font-semibold leading-5" :class="isCalled ? 'text-sm font-extrabold' : ''">{{ statusMessage }}</p>
                <slot name="action" />
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    status: {
        type: String,
        default: 'waiting',
    },
    formattedNumber: {
        type: String,
        default: '—',
    },
    currentlyServing: {
        type: String,
        default: '—',
    },
    waitingAhead: {
        type: [Number, String],
        default: null,
    },
    estimatedWaitMinutes: {
        type: [Number, String, null],
        default: null,
    },
    sessionActive: {
        type: Boolean,
        default: false,
    },
});

const isMyTurn = computed(() => ['in_service', 'called', 'completed'].includes(props.status));
const isCalled = computed(() => props.status === 'called');

const estimateDisplay = computed(() => {
    if (!props.sessionActive || props.estimatedWaitMinutes == null) return '—';
    return `± ${props.estimatedWaitMinutes}`;
});

const bannerClass = computed(() => {
    if (props.status === 'called') return 'bg-success-100 text-success-900';
    if (props.status === 'in_service') return 'bg-success-50 text-success-700';
    if (props.status === 'completed') return 'bg-stone-100 text-stone-700';
    if (props.status === 'skipped') return 'bg-warning-50 text-warning-700';
    if (props.status === 'cancelled') return 'bg-rose-50 text-rose-700';
    return 'bg-info-50 text-info-700';
});

const statusSubtext = computed(() => {
    switch (props.status) {
        case 'called':
            return 'GILIRAN ANDA!';
        case 'in_service':
            return 'SEDANG DILAYANI';
        case 'completed':
            return 'SELESAI';
        case 'skipped':
            return 'DILEWATI';
        case 'cancelled':
            return 'DIBATALKAN';
        case 'waiting':
            return 'MENUNGGU';
        default:
            return 'MEMERIKSA';
    }
});

const statusMessage = computed(() => {
    switch (props.status) {
        case 'called':
            return 'Silakan menuju meja pelayanan sekarang.';
        case 'in_service':
            return 'Nomor Anda sedang dilayani oleh petugas.';
        case 'completed':
            return 'Antrean Anda sudah selesai. Terima kasih.';
        case 'skipped':
            return 'Nomor Anda dilewati. Hubungi petugas jika membutuhkan bantuan.';
        case 'cancelled':
            return 'Antrean ini sudah dibatalkan.';
        default:
            return 'Tetap di sekitar toko dan pantau perubahan nomor antrean Anda.';
    }
});
</script>
