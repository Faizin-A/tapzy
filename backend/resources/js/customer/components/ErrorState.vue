<template>
    <section class="border-t-2 border-rose-600 bg-rose-50 px-4 py-5" role="alert">
        <p class="text-sm font-extrabold text-rose-800">Tidak dapat memuat halaman</p>
        <p class="mt-1.5 text-sm leading-6 text-rose-700">{{ message }}</p>
        <button
            type="button"
            class="mt-4 min-h-[44px] rounded-xl bg-rose-600 px-5 text-sm font-bold text-white transition-colors hover:bg-rose-700 active:bg-rose-700 focus-visible:ring-2 focus-visible:ring-rose-600 focus-visible:ring-offset-2"
            @click="$emit('retry')"
        >Coba lagi</button>
    </section>
</template>

<script setup>
defineProps({
    message: {
        type: String,
        required: true,
    },
});

defineEmits(['retry']);
</script>
