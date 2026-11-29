<template>
    <div class="mx-auto flex min-h-screen w-full max-w-[480px] flex-col bg-white">
        <header v-if="storeName" class="border-b-[3px] border-ink px-4 py-4">
            <h1 class="text-lg font-extrabold uppercase tracking-[0.1em] text-ink">{{ storeName }}</h1>
        </header>

        <main class="flex flex-1 flex-col">
            <slot />
        </main>
    </div>
</template>

<script setup>
defineProps({
    storeName: {
        type: String,
        default: '',
    },
});
</script>
