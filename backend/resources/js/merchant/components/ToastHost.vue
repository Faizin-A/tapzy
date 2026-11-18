<template>
    <Teleport to="body">
        <div class="pointer-events-none fixed inset-x-0 bottom-24 z-[70] flex flex-col items-center gap-2 px-4 sm:bottom-8">
            <TransitionGroup
                enter-active-class="transition duration-200 ease-out"
                enter-from-class="translate-y-2 opacity-0"
                enter-to-class="translate-y-0 opacity-100"
                leave-active-class="transition duration-150 ease-in"
                leave-from-class="translate-y-0 opacity-100"
                leave-to-class="translate-y-1 opacity-0"
            >
                <div
                    v-for="toast in toasts"
                    :key="toast.id"
                    class="pointer-events-auto flex w-full max-w-md items-start gap-3 rounded-2xl border px-4 py-3 text-sm font-medium shadow-float"
                    :class="toneClass(toast.tone)"
                    role="status"
                    aria-live="polite"
                >
                    <AppIcon :name="toast.tone === 'success' ? 'check' : toast.tone === 'error' ? 'alert' : 'info'" size="sm" class="mt-0.5 shrink-0" />
                    <p class="min-w-0 flex-1">{{ toast.message }}</p>
                    <button type="button" class="-mr-1 shrink-0 rounded-lg p-1 opacity-70 hover:opacity-100" aria-label="Tutup notifikasi" @click="dismiss(toast.id)">
                        <AppIcon name="close" size="xs" />
                    </button>
                </div>
            </TransitionGroup>
        </div>
    </Teleport>
</template>

<script setup>
import AppIcon from './AppIcon.vue';
import { toasts, useToast } from '../toast';

const { dismiss } = useToast();

function toneClass(tone) {
    return {
        success: 'border-success-200 bg-success-50 text-success-700',
        error: 'border-brand-200 bg-brand-50 text-brand-700',
        info: 'border-info-200 bg-info-50 text-info-700',
    }[tone] ?? 'border-line bg-white text-ink';
}
</script>
