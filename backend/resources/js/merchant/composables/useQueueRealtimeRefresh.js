import { computed, inject, onMounted, onUnmounted, ref, watch } from 'vue';

const POLL_INTERVAL = 5000;
const EVENT_DEBOUNCE = 150;

export function useQueueRealtimeRefresh(load) {
    const merchantRealtime = inject('merchantRealtime', null);
    const polling = ref(false);
    const inFlight = ref(false);
    const pending = ref(false);
    const disposed = ref(false);
    let poller = null;
    let debounceTimer = null;
    let removeQueueListener = null;

    const channelStatus = computed(() => merchantRealtime?.status?.value ?? 'disconnected');

    function stopPolling() {
        if (poller !== null) window.clearInterval(poller);
        poller = null;
        polling.value = false;
    }

    function startPolling() {
        if (poller !== null || disposed.value) return;
        polling.value = true;
        poller = window.setInterval(() => {
            if (!document.hidden) refresh();
        }, POLL_INTERVAL);
    }

    async function refresh() {
        if (disposed.value) return;
        if (inFlight.value) {
            pending.value = true;
            return;
        }

        inFlight.value = true;
        try {
            await load();
        } finally {
            inFlight.value = false;
            if (pending.value && !disposed.value) {
                pending.value = false;
                scheduleEventRefresh();
            }
        }
    }

    function scheduleEventRefresh() {
        if (debounceTimer !== null) window.clearTimeout(debounceTimer);
        debounceTimer = window.setTimeout(() => {
            debounceTimer = null;
            refresh();
        }, EVENT_DEBOUNCE);
    }

    function syncConnection(status) {
        if (status === 'connected') {
            stopPolling();
            refresh();
        } else {
            startPolling();
        }
    }

    function handleVisibility() {
        if (!document.hidden) {
            refresh();
            if (channelStatus.value !== 'connected') startPolling();
        }
    }

    onMounted(() => {
        removeQueueListener = merchantRealtime?.onQueueChanged?.(scheduleEventRefresh) ?? null;
        document.addEventListener('visibilitychange', handleVisibility);
        refresh();
        syncConnection(channelStatus.value);
    });

    watch(channelStatus, syncConnection);

    onUnmounted(() => {
        disposed.value = true;
        stopPolling();
        if (debounceTimer !== null) window.clearTimeout(debounceTimer);
        removeQueueListener?.();
        document.removeEventListener('visibilitychange', handleVisibility);
    });

    return { refresh, polling, channelStatus };
}
