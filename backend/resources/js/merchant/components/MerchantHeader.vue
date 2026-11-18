<template>
    <header class="sticky top-0 z-30 border-b border-line/80 bg-canvas/90 backdrop-blur-lg">
        <div class="mx-auto max-w-5xl px-4 pb-3 pt-3 sm:px-6 sm:pt-4">
            <div class="flex items-center gap-3">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-brand-600 text-sm font-black tracking-tight text-white shadow-card sm:h-11 sm:w-11">
                    TZ
                </span>
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2">
                        <h1 class="truncate text-[1.0625rem] font-extrabold leading-6 tracking-tight text-ink sm:text-xl">{{ storeName }}</h1>
                        <span
                            class="hidden shrink-0 rounded-full px-2 py-0.5 text-[0.625rem] font-bold uppercase tracking-wide ring-1 ring-inset sm:inline-flex"
                            :class="isOperational ? 'bg-success-50 text-success-700 ring-success-200' : 'bg-brand-50 text-brand-700 ring-brand-200'"
                        >
                            {{ isOperational ? 'Buka' : 'Tutup' }}
                        </span>
                    </div>
                    <div class="mt-0.5 flex items-center gap-2 text-[0.6875rem] font-medium text-muted">
                        <span class="inline-flex items-center gap-1">
                            <span class="h-1.5 w-1.5 rounded-full" :class="realtimeStatus === 'connected' ? 'bg-success-600' : 'bg-warning-500'" />
                            {{ realtimeStatus === 'connected' ? 'Live' : 'Polling' }}
                        </span>
                        <span aria-hidden="true">·</span>
                        <span>TAPZY Merchant</span>
                    </div>
                </div>
                <button
                    type="button"
                    class="flex shrink-0 items-center gap-2 rounded-2xl border border-line bg-white px-3 py-2 text-left shadow-card transition-colors hover:border-stone-300"
                    :aria-label="hasActiveSession ? 'Kelola sesi antrean' : 'Buka sesi antrean'"
                    @click="$emit('open-session')"
                >
                    <span class="flex h-7 w-7 items-center justify-center rounded-xl" :class="hasActiveSession ? 'bg-success-50 text-success-700' : 'bg-warning-50 text-warning-700'">
                        <AppIcon :name="hasActiveSession ? 'clock' : 'plus'" size="xs" :stroke-width="2.2" />
                    </span>
                    <span class="hidden text-left xs:block sm:block">
                        <span class="block text-[0.6875rem] font-bold uppercase tracking-wide text-muted">Sesi</span>
                        <span class="block text-xs font-bold text-ink">{{ hasActiveSession ? 'Aktif' : 'Buka' }}</span>
                    </span>
                </button>
            </div>

            <div class="mt-3">
                <StatStrip :stats="stats" />
            </div>
        </div>
    </header>
</template>

<script setup>
import { computed, inject } from 'vue';
import AppIcon from './AppIcon.vue';
import StatStrip from './StatStrip.vue';
import { useMerchantContext } from '../composables/useMerchantContext';

defineEmits(['open-session']);

const { stats, storeName, hasActiveSession, isOperational } = useMerchantContext();
const merchantRealtime = inject('merchantRealtime', null);
const realtimeStatus = computed(() => merchantRealtime?.status?.value ?? 'disconnected');
</script>
