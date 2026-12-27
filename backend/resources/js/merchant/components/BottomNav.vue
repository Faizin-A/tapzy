<template>
    <nav class="fixed inset-x-0 bottom-0 z-40 border-t border-line bg-canvas/95" aria-label="Navigasi merchant">
        <div class="mx-auto grid max-w-7xl grid-cols-5 items-end px-4 pb-[max(0.5rem,env(safe-area-inset-bottom))] pt-2 sm:px-6">
            <RouterLink
                v-for="item in items"
                :key="item.to"
                :to="item.to"
                class="group flex min-w-0 flex-col items-center gap-1 rounded-lg px-2 py-1 text-xs font-medium transition-colors"
                :class="isActive(item) ? 'bg-brand-50 text-brand-700' : 'text-muted hover:bg-stone-100'"
                :aria-current="isActive(item) ? 'page' : undefined"
            >
                <span
                    v-if="item.center"
                    class="flex h-9 w-9 items-center justify-center rounded-lg bg-brand-600 text-white transition-colors group-active:bg-brand-700"
                >
                    <AppIcon :name="item.icon" size="md" :stroke-width="1.8" />
                </span>
                <span v-else class="flex h-9 w-9 items-center justify-center rounded-lg">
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
    { label: 'Langganan', to: '/subscription', icon: 'wallet', match: ['/subscription'] },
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
