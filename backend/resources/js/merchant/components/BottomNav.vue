<template>
    <nav class="fixed inset-x-0 bottom-0 z-40 border-t border-line bg-white/95 backdrop-blur-md" aria-label="Navigasi merchant">
        <div class="mx-auto grid max-w-lg grid-cols-4 items-end px-2 pb-[max(0.45rem,env(safe-area-inset-bottom))] pt-1.5">
            <RouterLink
                v-for="item in items"
                :key="item.to"
                :to="item.to"
                class="group flex min-w-0 flex-col items-center gap-1 rounded-xl px-1 py-1.5 text-[0.625rem] font-bold uppercase tracking-[0.08em] transition-colors"
                :class="isActive(item) ? 'text-brand-600' : 'text-stone-400 hover:text-stone-700'"
                :aria-current="isActive(item) ? 'page' : undefined"
            >
                <span
                    v-if="item.center"
                    class="relative -mt-5 flex h-12 w-12 items-center justify-center rounded-2xl border-4 border-canvas shadow-float transition-transform group-active:scale-95"
                    :class="isActive(item) ? 'bg-brand-700 text-white' : 'bg-brand-600 text-white'"
                >
                    <AppIcon :name="item.icon" size="lg" :stroke-width="2" />
                </span>
                <span v-else class="flex h-7 w-7 items-center justify-center rounded-lg" :class="isActive(item) ? 'bg-brand-50' : ''">
                    <AppIcon :name="item.icon" size="sm" />
                </span>
                <span class="truncate">{{ item.label }}</span>
            </RouterLink>
        </div>
    </nav>
</template>

<script setup>
import { computed } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import AppIcon from './AppIcon.vue';

const route = useRoute();

const items = [
    { label: 'Reset', to: '/reset', icon: 'reset', match: ['/reset'] },
    { label: 'Tambah', to: '/queues/manual', icon: 'plus', center: true, match: ['/queues/manual'] },
    { label: 'Daftar', to: '/queues', icon: 'list', match: ['/queues'] },
    { label: 'Akun', to: '/profile', icon: 'user', match: ['/profile', '/products', '/notifications'] },
];

const currentPath = computed(() => route.path);

function isActive(item) {
    if (item.to === '/queues') {
        return currentPath.value === '/queues' || /^\/queues\/\d+$/.test(currentPath.value);
    }

    return item.match.some((prefix) => currentPath.value === prefix || currentPath.value.startsWith(`${prefix}/`));
}
</script>
