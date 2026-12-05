<template>
    <div class="mx-auto flex min-h-dvh w-full max-w-[640px] flex-col bg-canvas shadow-[0_0_42px_rgba(37,39,42,0.065)]">
        <div
            v-if="(storeName && !hideHeader) || $slots.subheader"
            :class="stickyHeader ? 'sticky top-0 z-30 shadow-sm' : ''"
        >
            <header v-if="storeName && !hideHeader" class="border-b border-line/80 bg-white px-4 py-3.5 sm:px-6">
                <div class="flex items-center justify-between gap-3">
                    <h1 class="truncate text-sm font-bold uppercase tracking-[0.12em] text-ink">{{ storeName }}</h1>
                    <span class="shrink-0 rounded-full border border-brand-100 bg-brand-50 px-2.5 py-1 text-[10px] font-bold uppercase tracking-[0.12em] text-brand-700">TAPZY</span>
                </div>
            </header>

            <slot name="subheader" />
        </div>

        <main class="flex flex-1 flex-col">
            <slot />
        </main>

        <slot name="footer" />

        <div
            v-if="$slots.bottom"
            class="sticky bottom-0 z-30 mt-auto border-t border-line/80 bg-white pb-[env(safe-area-inset-bottom)] shadow-[0_-5px_18px_rgba(15,23,42,0.055)]"
        >
            <slot name="bottom" />
        </div>
    </div>
</template>

<script setup>
defineProps({
    storeName: {
        type: String,
        default: '',
    },
    hideHeader: {
        type: Boolean,
        default: false,
    },
    stickyHeader: {
        type: Boolean,
        default: false,
    },
});
</script>
