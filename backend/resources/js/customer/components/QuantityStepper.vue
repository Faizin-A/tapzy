<template>
    <div class="inline-flex items-center rounded-xl border border-line bg-white shadow-sm">
        <button
            type="button"
            class="flex h-11 w-11 items-center justify-center rounded-l-xl text-lg font-extrabold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-inset active:bg-stone-100 disabled:cursor-not-allowed disabled:text-stone-300"
            :class="quantity <= 1 && min === 0 ? 'text-rose-600 hover:bg-rose-50' : 'text-ink hover:bg-canvas'"
            :disabled="disabled || quantity <= min"
            :aria-label="quantity <= 1 && min === 0 ? 'Batalkan item' : 'Kurangi jumlah'"
            @click="$emit('decrease')"
        >&minus;</button>
        <span
            class="flex h-11 min-w-[38px] items-center justify-center border-x border-line bg-canvas px-1.5 text-sm font-bold tabular-nums text-ink"
            aria-live="polite"
        >{{ quantity }}</span>
        <button
            type="button"
            class="flex h-11 w-11 items-center justify-center rounded-r-xl text-lg font-extrabold text-brand-700 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-inset hover:bg-brand-50 active:bg-brand-100 disabled:cursor-not-allowed disabled:text-stone-300"
            :disabled="disabled || quantity >= max"
            aria-label="Tambah jumlah"
            @click="$emit('increase')"
        >+</button>
    </div>
</template>

<script setup>
defineProps({
    quantity: {
        type: Number,
        required: true,
    },
    min: {
        type: Number,
        default: 0,
    },
    max: {
        type: Number,
        default: 99,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
});

defineEmits(['increase', 'decrease']);
</script>
