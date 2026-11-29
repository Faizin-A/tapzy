<template>
    <div class="inline-flex items-center">
        <button
            type="button"
            class="flex h-10 w-10 items-center justify-center rounded-l-lg border-2 border-r-0 border-stone-300 text-lg font-bold text-ink transition-colors active:bg-stone-100 disabled:cursor-not-allowed disabled:text-stone-300"
            :disabled="disabled || quantity <= min"
            aria-label="Kurangi jumlah"
            @click="$emit('decrease')"
        >&minus;</button>
        <span
            class="flex h-10 min-w-[36px] items-center justify-center border-y-2 border-stone-300 bg-white px-1 text-sm font-extrabold text-ink"
            aria-live="polite"
        >{{ quantity }}</span>
        <button
            type="button"
            class="flex h-10 w-10 items-center justify-center rounded-r-lg border-2 border-l-0 border-stone-300 text-lg font-bold text-ink transition-colors active:bg-stone-100 disabled:cursor-not-allowed disabled:text-stone-300"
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
        default: 1,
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
