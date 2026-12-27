<template>
    <header class="sticky top-0 z-30 border-b border-line bg-canvas/95">
        <div class="mx-auto max-w-7xl px-4 pb-3 pt-3 sm:px-6 sm:pt-4">
            <div class="flex items-center gap-3">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-ink text-sm font-semibold tracking-tight text-white sm:h-11 sm:w-11">
                    TZ
                </span>
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2">
                        <h1 class="truncate text-[1.0625rem] font-medium leading-6 tracking-tight text-ink sm:text-xl">{{ storeName }}</h1>
                        <span
                            class="hidden shrink-0 items-center gap-1.5 rounded-md px-2 py-1 text-xs font-medium sm:inline-flex"
                            :class="operationLabel === 'Buka' ? 'bg-success-50 text-success-700' : operationLabel === 'Terkunci' ? 'bg-warning-50 text-warning-800' : 'bg-stone-100 text-muted'"
                        >
                            {{ operationLabel }}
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
                    class="flex shrink-0 items-center gap-2 rounded-lg border border-line bg-white px-3 py-2 text-left transition-colors hover:bg-stone-50"
                    :aria-label="hasActiveSession ? 'Kelola sesi antrean' : 'Buka sesi antrean'"
                    @click="$emit('open-session')"
                >
                    <span class="flex h-7 w-7 items-center justify-center rounded-lg text-muted" :class="hasActiveSession ? 'bg-success-50 text-success-700' : 'bg-stone-100 text-muted'">
                        <AppIcon :name="hasActiveSession ? 'clock' : 'plus'" size="xs" :stroke-width="2.2" />
                    </span>
                    <span class="hidden text-left xs:block sm:block">
                        <span class="block text-xs text-muted">Sesi</span>
                        <span class="block text-sm font-medium text-ink">{{ hasActiveSession ? 'Aktif' : 'Buka' }}</span>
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

const { stats, storeName, hasActiveSession, isOperational, canOperate } = useMerchantContext();
const operationLabel = computed(() => {
    if (!isOperational.value) return 'Tutup';
    return canOperate.value ? 'Buka' : 'Terkunci';
});
const merchantRealtime = inject('merchantRealtime', null);
const realtimeStatus = computed(() => merchantRealtime?.status?.value ?? 'disconnected');
</script>
