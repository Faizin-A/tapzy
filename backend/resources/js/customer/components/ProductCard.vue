<template>
    <div class="flex items-center justify-between gap-3 border-b border-stone-200 py-3">
        <div class="min-w-0 flex-1">
            <p class="text-sm font-bold text-ink">{{ product.name }}</p>
            <p class="mt-0.5 text-sm font-bold text-muted">{{ formatRupiah(product.price) }}</p>
            <p v-if="!product.is_available" class="mt-0.5 text-xs font-bold text-rose-600">Tidak tersedia</p>
        </div>
        <div v-if="product.is_available">
            <button
                v-if="quantity === 0"
                type="button"
                class="flex h-10 w-10 items-center justify-center rounded-lg border-2 border-stone-300 text-xl font-bold text-ink transition-colors active:bg-stone-100 focus-visible:ring-2 focus-visible:ring-info-600 focus-visible:ring-offset-2"
                :aria-label="`Tambah ${product.name}`"
                @click="$emit('add')"
            >+</button>
            <QuantityStepper
                v-else
                :quantity="quantity"
                @decrease="$emit('decrease')"
                @increase="$emit('increase')"
            />
        </div>
    </div>
</template>

<script setup>
import QuantityStepper from './QuantityStepper.vue';
import { formatRupiah } from '../format';

defineProps({
    product: {
        type: Object,
        required: true,
    },
    quantity: {
        type: Number,
        default: 0,
    },
});

defineEmits(['add', 'increase', 'decrease']);
</script>
