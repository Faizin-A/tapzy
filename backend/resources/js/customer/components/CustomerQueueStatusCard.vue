<template>
    <div>
        <div class="grid grid-cols-3 divide-x divide-stone-200 border-b border-stone-200">
            <div class="px-3 py-4 text-center">
                <p class="text-[10px] font-bold uppercase tracking-wider text-muted">NOMOR</p>
                <p class="mt-1 text-2xl font-extrabold text-ink">{{ currentlyServing }}</p>
                <p class="mt-0.5 text-[10px] font-bold uppercase text-muted">SEDANG DILAYANI</p>
            </div>
            <div class="px-3 py-4 text-center">
                <p class="text-[10px] font-bold uppercase tracking-wider text-muted">MENUNGGU</p>
                <p class="mt-1 text-2xl font-extrabold text-ink">{{ isMyTurn ? '-' : waitingAhead }}</p>
                <p class="mt-0.5 text-[10px] font-bold uppercase text-muted">ANTRIAN LAGI</p>
            </div>
            <div class="px-3 py-4 text-center">
                <p class="text-[10px] font-bold uppercase tracking-wider text-muted">WAKTU</p>
                <p class="mt-1 text-2xl font-extrabold text-ink">{{ isMyTurn ? '-' : estimateDisplay }}</p>
                <p class="mt-0.5 text-[10px] font-bold uppercase text-muted">MENIT MENUNGGU</p>
            </div>
        </div>

        <div
            class="px-4 py-5 text-center text-white transition-colors duration-300"
            :class="bannerClass"
            role="status"
            aria-live="polite"
        >
            <p class="text-xs font-bold uppercase tracking-[0.15em]">NOMOR ANTRIAN KAMU</p>
            <p class="mt-2 text-5xl font-extrabold tracking-tight">{{ formattedNumber }}</p>
            <p v-if="statusSubtext" class="mt-1 text-sm font-bold uppercase">{{ statusSubtext }}</p>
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
        default: 0,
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

const estimateDisplay = computed(() => {
    if (!props.sessionActive || props.estimatedWaitMinutes == null) return '—';
    return `± ${props.estimatedWaitMinutes}`;
});

const bannerClass = computed(() => {
    if (['in_service', 'called'].includes(props.status)) return 'bg-success-600';
    if (props.status === 'completed') return 'bg-success-600';
    if (props.status === 'skipped') return 'bg-warning-500';
    if (props.status === 'cancelled') return 'bg-rose-600';
    return 'bg-info-600';
});

const statusSubtext = computed(() => {
    switch (props.status) {
        case 'in_service':
        case 'called':
            return 'SEDANG DILAYANI';
        case 'completed':
            return 'SELESAI';
        case 'skipped':
            return 'DILEWATI';
        case 'cancelled':
            return 'DIBATALKAN';
        default:
            return '';
    }
});
</script>
