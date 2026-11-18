<template>
    <section
        class="overflow-hidden rounded-3xl border p-5 text-center shadow-card transition-colors duration-300"
        :class="cardClass"
        role="status"
        aria-live="polite"
    >
        <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full" :class="iconWrapClass">
            <svg viewBox="0 0 24 24" fill="none" class="h-8 w-8" aria-hidden="true">
                <path :d="iconPath" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
        </div>

        <p class="mt-4 text-[0.68rem] font-extrabold uppercase leading-tight tracking-[0.16em] sm:text-xs sm:tracking-[0.24em]" :class="labelClass">
            {{ label }}
        </p>
        <p class="mt-2 text-4xl font-extrabold tracking-tight sm:text-5xl" :class="[numberClass, status === 'called' ? 'queue-called-pulse' : '']">
            {{ formattedNumber }}
        </p>
        <p class="mt-3 text-base font-extrabold leading-6" :class="messageClass">
            {{ message }}
        </p>

        <div v-if="status === 'waiting'" class="mt-4 grid grid-cols-2 gap-3 text-left">
            <div class="rounded-2xl bg-white/70 p-3 backdrop-blur">
                <p class="text-xs font-bold uppercase tracking-wide text-muted">Menunggu di depan</p>
                <p class="mt-1 text-2xl font-extrabold text-ink">{{ waitingAhead }}</p>
            </div>
            <div class="rounded-2xl bg-white/70 p-3 backdrop-blur">
                <p class="text-xs font-bold uppercase tracking-wide text-muted">Estimasi tunggu</p>
                <p class="mt-1 text-2xl font-extrabold text-ink">{{ estimateLabel }}</p>
            </div>
        </div>

        <div v-if="status === 'completed' && order" class="mt-4 rounded-2xl bg-white/75 p-4 text-left backdrop-blur">
            <p class="text-xs font-bold uppercase tracking-wide text-muted">Ringkasan pesanan</p>
            <p class="mt-1 text-sm font-bold text-ink">
                {{ order.total_items }} item · {{ formatMoney(order.total_price) }}
            </p>
            <p v-if="order.order_code" class="mt-1 text-xs font-medium text-muted">
                Kode pesanan {{ order.order_code }}
            </p>
        </div>

        <p v-if="status === 'cancelled'" class="mt-4 rounded-2xl bg-white/75 px-4 py-3 text-sm font-medium text-muted backdrop-blur">
            Nomor antrean {{ formattedNumber }} telah dibatalkan.
        </p>
    </section>
</template>

<script setup>
import { computed } from 'vue';
import { formatRupiah } from '../format';

const props = defineProps({
    status: {
        type: String,
        default: 'waiting',
    },
    formattedNumber: {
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
    order: {
        type: Object,
        default: null,
    },
});

const statusConfig = computed(() => {
    switch (props.status) {
        case 'called':
            return {
                label: 'NOMOR KAMU DIPANGGIL',
                message: 'Silakan menuju petugas sekarang.',
                card: 'border-cyan-300 bg-cyan-50',
                iconWrap: 'bg-cyan-100 text-cyan-700',
                labelColor: 'text-cyan-700',
                numberColor: 'text-cyan-800',
                messageColor: 'text-cyan-800',
                icon: 'volume',
            };
        case 'in_service':
            return {
                label: 'SEDANG DILAYANI',
                message: 'Petugas sedang melayani kamu.',
                card: 'border-brand-300 bg-brand-50',
                iconWrap: 'bg-brand-100 text-brand-700',
                labelColor: 'text-brand-700',
                numberColor: 'text-brand-800',
                messageColor: 'text-brand-800',
                icon: 'user-check',
            };
        case 'completed':
            return {
                label: 'ANTREAN SELESAI',
                message: 'Terima kasih, pelayanan kamu telah selesai.',
                card: 'border-success-200 bg-success-50',
                iconWrap: 'bg-success-100 text-success-700',
                labelColor: 'text-success-700',
                numberColor: 'text-success-800',
                messageColor: 'text-success-800',
                icon: 'check',
            };
        case 'skipped':
            return {
                label: 'ANTREAN DILEWATI',
                message: 'Nomor antrean kamu telah dilewati. Silakan hubungi petugas.',
                card: 'border-warning-300 bg-warning-50',
                iconWrap: 'bg-warning-100 text-warning-700',
                labelColor: 'text-warning-700',
                numberColor: 'text-warning-800',
                messageColor: 'text-warning-800',
                icon: 'alert',
            };
        case 'cancelled':
            return {
                label: 'ANTREAN DIBATALKAN',
                message: 'Antrean ini telah dibatalkan.',
                card: 'border-rose-200 bg-rose-50',
                iconWrap: 'bg-rose-100 text-rose-700',
                labelColor: 'text-rose-700',
                numberColor: 'text-rose-800',
                messageColor: 'text-rose-800',
                icon: 'x',
            };
        default:
            return {
                label: 'MENUNGGU',
                message: 'Mohon tunggu, giliran kamu akan segera tiba.',
                card: 'border-info-200 bg-info-50',
                iconWrap: 'bg-info-100 text-info-700',
                labelColor: 'text-info-700',
                numberColor: 'text-info-800',
                messageColor: 'text-info-800',
                icon: 'clock',
            };
    }
});

const cardClass = computed(() => statusConfig.value.card);
const iconWrapClass = computed(() => statusConfig.value.iconWrap);
const labelClass = computed(() => statusConfig.value.labelColor);
const numberClass = computed(() => statusConfig.value.numberColor);
const messageClass = computed(() => statusConfig.value.messageColor);
const label = computed(() => statusConfig.value.label);
const message = computed(() => statusConfig.value.message);
const iconPath = computed(() => {
    switch (statusConfig.value.icon) {
        case 'volume':
            return 'M11 5 6 9H2v6h4l5 4V5Zm4.5 1.5a6 6 0 0 1 0 11m2.5-13.5a9 9 0 0 1 0 16';
        case 'user-check':
            return 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 7a4 4 0 1 0 0 .01M22 11l-3 3-2-2';
        case 'check':
            return 'M20 6 9 17l-5-5';
        case 'alert':
            return 'M12 9v4m0 4h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z';
        case 'x':
            return 'm15 9-6 6m0-6 6 6M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Z';
        default:
            return 'M12 6v6l4 2M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z';
    }
});

const estimateLabel = computed(() => {
    if (props.status !== 'waiting') return '';
    if (!props.sessionActive || props.estimatedWaitMinutes == null) return '—';
    return `${props.estimatedWaitMinutes} menit`;
});

function formatMoney(value) {
    return formatRupiah(value);
}
</script>

<style scoped>
.queue-called-pulse {
    animation: queue-called-pulse 1.4s ease-in-out infinite;
}

@keyframes queue-called-pulse {
    0%, 100% { transform: scale(1); }
    50% { transform: scale(1.07); }
}

@media (prefers-reduced-motion: reduce) {
    .queue-called-pulse { animation: none; }
}
</style>
