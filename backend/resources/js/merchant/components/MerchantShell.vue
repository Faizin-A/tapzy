<template>
    <div class="min-h-dvh bg-canvas">
        <template v-if="isLogin">
            <RouterView />
        </template>
        <template v-else>
            <MerchantHeader @open-session="sessionOpen = true" />
            <main class="mx-auto w-full max-w-7xl px-4 pb-32 pt-4 sm:px-6 sm:pt-6">
                <p v-if="context.state.error && !context.state.loaded" role="alert" class="mb-4 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800">
                    {{ context.state.error }}
                    <button type="button" class="ml-1 font-bold underline" @click="context.refresh()">Coba lagi</button>
                </p>
                <div v-if="context.state.loaded && !context.canOperate.value" class="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-warning-200 bg-warning-50 p-3 text-sm text-warning-900">
                    <span>Subscription toko tidak aktif. Operasional antrean dan pesanan diblokir.</span>
                    <RouterLink to="/subscription" class="font-bold underline">Buka langganan</RouterLink>
                </div>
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
import { RouterLink, RouterView, useRoute } from 'vue-router';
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
