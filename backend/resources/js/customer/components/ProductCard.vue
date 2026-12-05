<template>
    <div class="flex items-center justify-between gap-3 rounded-xl border border-line/90 bg-white p-4 shadow-sm transition-colors" :class="quantity > 0 ? 'border-l-[3px] border-l-brand-600 border-brand-300 bg-brand-50/35' : ''">
        <div class="min-w-0 flex-1">
            <div class="flex items-center gap-2">
                <p class="text-sm font-bold leading-5 text-ink">{{ product.name }}</p>
                <span v-if="product.category" class="rounded-full bg-canvas px-2 py-0.5 text-[10px] font-semibold text-muted">{{ product.category }}</span>
            </div>
            <p v-if="product.description" class="mt-1 line-clamp-2 text-xs leading-5 text-muted">{{ product.description }}</p>
            <p class="mt-1.5 text-base font-extrabold tabular-nums tracking-tight text-brand-700">{{ formatRupiah(product.price) }}</p>
            <p v-if="!product.is_available" class="mt-1 text-xs font-bold text-rose-600">Tidak tersedia</p>
        </div>
        <div v-if="product.is_available" class="shrink-0">
            <button
                v-if="quantity === 0"
                type="button"
                class="flex h-11 min-w-[44px] items-center justify-center rounded-xl bg-brand-600 px-3.5 text-sm font-extrabold text-white shadow-sm transition-colors hover:bg-brand-700 active:bg-brand-800 focus-visible:ring-2 focus-visible:ring-brand-600 focus-visible:ring-offset-2"
                :aria-label="`Tambah ${product.name}`"
                @click="$emit('add')"
            >+ Tambah</button>
            <QuantityStepper
                v-else
                :quantity="quantity"
                :min="0"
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
