<template>
    <div class="grid grid-cols-3 divide-x divide-line rounded-xl border border-line bg-white" aria-label="Ringkasan sesi antrean aktif">
        <div class="px-3 py-2.5 sm:px-4 sm:py-3">
            <p class="text-xs text-muted">Antrean aktif</p>
            <p class="mt-1 font-mono text-2xl font-medium leading-7 tabular-nums text-brand-700 sm:text-3xl">{{ stats.active }}</p>
        </div>
        <div class="px-3 py-2.5 sm:px-4 sm:py-3">
            <p class="text-xs text-muted">Selesai</p>
            <p class="mt-1 font-mono text-xl font-medium leading-6 tabular-nums text-ink sm:text-2xl">{{ stats.completed }}</p>
        </div>
        <div class="px-3 py-2.5 sm:px-4 sm:py-3">
            <p class="text-xs text-muted">Total sesi</p>
            <p class="mt-1 font-mono text-xl font-medium leading-6 tabular-nums text-ink sm:text-2xl">{{ stats.total }}</p>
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
