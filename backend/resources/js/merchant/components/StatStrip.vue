<template>
    <div class="grid grid-cols-3 gap-2 sm:gap-3" aria-label="Statistik antrean hari ini">
        <div class="rounded-2xl border border-info-100 bg-info-50 px-3 py-2.5 sm:px-4 sm:py-3">
            <p class="text-[0.625rem] font-bold uppercase tracking-[0.12em] text-info-700/70 sm:text-[0.6875rem]">Antrian</p>
            <p class="mt-0.5 text-xl font-extrabold leading-7 tracking-tight text-info-700 sm:text-2xl">{{ stats.active }}</p>
        </div>
        <div class="rounded-2xl border border-success-200 bg-success-50 px-3 py-2.5 sm:px-4 sm:py-3">
            <p class="text-[0.625rem] font-bold uppercase tracking-[0.12em] text-success-700/70 sm:text-[0.6875rem]">Selesai</p>
            <p class="mt-0.5 text-xl font-extrabold leading-7 tracking-tight text-success-700 sm:text-2xl">{{ stats.completed }}</p>
        </div>
        <div class="rounded-2xl border border-cyan-300 bg-cyan-50 px-3 py-2.5 sm:px-4 sm:py-3">
            <p class="text-[0.625rem] font-bold uppercase tracking-[0.12em] text-brand-700/70 sm:text-[0.6875rem]">Total</p>
            <p class="mt-0.5 text-xl font-extrabold leading-7 tracking-tight text-brand-700 sm:text-2xl">{{ stats.total }}</p>
        </div>
    </div>
</template>

<script setup>
defineProps({
    stats: {
        type: Object,
        default: () => ({ active: 0, completed: 0, total: 0 }),
    },
});
</script>
