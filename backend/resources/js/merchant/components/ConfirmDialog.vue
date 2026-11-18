<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="open"
                class="fixed inset-0 z-[80] flex items-end justify-center bg-ink/45 p-0 backdrop-blur-[2px] sm:items-center sm:p-6"
                role="dialog"
                aria-modal="true"
                :aria-label="title"
                @click.self="!busy && $emit('cancel')"
            >
                <div class="w-full max-w-md rounded-t-3xl bg-white p-5 shadow-float sm:rounded-3xl sm:p-6">
                    <div class="flex items-start gap-3">
                        <span
                            class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl"
                            :class="iconClass"
                        >
                            <AppIcon :name="tone === 'danger' ? 'alert' : 'info'" size="md" />
                        </span>
                        <div class="min-w-0 pt-0.5">
                            <h2 class="text-lg font-bold tracking-tight text-ink">{{ title }}</h2>
                            <p class="mt-1 text-sm leading-6 text-muted">{{ message }}</p>
                        </div>
                    </div>
                    <div class="mt-6 grid grid-cols-2 gap-2">
                        <button type="button" class="merchant-btn-secondary" :disabled="busy" @click="$emit('cancel')">
                            {{ cancelLabel }}
                        </button>
                        <button
                            type="button"
                            class="inline-flex items-center justify-center gap-2 rounded-[0.875rem] px-4 py-3 text-sm font-bold text-white disabled:cursor-not-allowed disabled:opacity-55"
                            :class="tone === 'danger' ? 'bg-rose-600 hover:bg-rose-700' : 'bg-brand-600 hover:bg-brand-700'"
                            :disabled="busy"
                            :aria-busy="busy"
                            @click="$emit('confirm')"
                        >
                            <span v-if="busy" class="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" />
                            {{ busy ? 'Memproses...' : confirmLabel }}
                        </button>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<script setup>
import { computed, onUnmounted, watch } from 'vue';
import AppIcon from './AppIcon.vue';

const props = defineProps({
    open: { type: Boolean, default: false },
    title: { type: String, default: 'Konfirmasi' },
    message: { type: String, default: '' },
    confirmLabel: { type: String, default: 'Ya' },
    cancelLabel: { type: String, default: 'Tidak' },
    tone: { type: String, default: 'danger' },
    busy: { type: Boolean, default: false },
});

const emit = defineEmits(['confirm', 'cancel']);

const iconClass = computed(() => (props.tone === 'danger' ? 'bg-rose-100 text-rose-700' : 'bg-brand-100 text-brand-700'));

function onKeydown(event) {
    if (event.key === 'Escape' && props.open && !props.busy) emit('cancel');
}

watch(
    () => props.open,
    (open) => {
        if (open) {
            document.addEventListener('keydown', onKeydown);
        } else {
            document.removeEventListener('keydown', onKeydown);
        }
    },
);

onUnmounted(() => document.removeEventListener('keydown', onKeydown));
</script>
