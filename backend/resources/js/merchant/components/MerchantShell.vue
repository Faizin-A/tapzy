<template>
    <div class="min-h-dvh bg-canvas">
        <template v-if="isLogin">
            <RouterView />
        </template>
        <template v-else>
            <MerchantHeader @open-session="sessionOpen = true" />
            <main class="mx-auto w-full max-w-5xl px-4 pb-32 pt-4 sm:px-6 sm:pt-5">
                <p v-if="context.state.error && !context.state.loaded" role="alert" class="mb-4 rounded-2xl border border-brand-200 bg-brand-50 p-3 text-sm text-brand-700">
                    {{ context.state.error }}
                    <button type="button" class="ml-1 font-bold underline" @click="context.refresh()">Coba lagi</button>
                </p>
                <RouterView />
            </main>
            <BottomNav />
            <SessionSheet :open="sessionOpen" @close="sessionOpen = false" />
            <ToastHost />
        </template>
    </div>
</template>

<script setup>
import { computed, inject, onMounted, onUnmounted, provide, ref, watch } from 'vue';
import { RouterView, useRoute } from 'vue-router';
import { getCurrentUser } from '../api';
import { merchantRealtimeStatus } from '../realtimeStatus';
import { useMerchantContext } from '../composables/useMerchantContext';
import BottomNav from './BottomNav.vue';
import MerchantHeader from './MerchantHeader.vue';
import SessionSheet from './SessionSheet.vue';
import ToastHost from './ToastHost.vue';

const route = useRoute();
const context = useMerchantContext();
const isLogin = computed(() => route.name === 'merchant-login');
const sessionOpen = ref(false);
const realtime = inject('realtime', null);
const status = ref('disconnected');
const storeId = ref(null);
const listeners = new Set();
let subscription = null;
let stopConnectionWatch = null;
let stopSubscriptionWatch = null;

function updateStatus() {
    status.value = merchantRealtimeStatus(realtime?.status.value, Boolean(subscription?.active.value));
}

function onQueueChanged(listener) {
    listeners.add(listener);
    return () => listeners.delete(listener);
}

provide('merchantRealtime', { status, storeId, onQueueChanged });

async function setupRealtime() {
    status.value = 'connecting';

    try {
        const user = await getCurrentUser();
        storeId.value = user?.store?.id ?? null;

        if (!storeId.value || !realtime) {
            status.value = 'disconnected';
            return;
        }

        subscription = realtime.subscribePrivate(`stores.${storeId.value}.queues`, '.queue.changed', (payload) => {
            listeners.forEach((listener) => listener(payload));
        });
        stopConnectionWatch = watch(() => realtime.status.value, updateStatus);
        stopSubscriptionWatch = watch(subscription.active, updateStatus);
        updateStatus();
    } catch {
        status.value = 'disconnected';
    }
}

watch(
    () => route.name,
    (name) => {
        if (name !== 'merchant-login') context.refresh({ silent: context.state.loaded });
    },
);

onMounted(async () => {
    if (!isLogin.value) await context.refresh();
    await setupRealtime();
});

onUnmounted(() => {
    stopConnectionWatch?.();
    stopSubscriptionWatch?.();
    subscription?.unsubscribe?.();
});
</script>
