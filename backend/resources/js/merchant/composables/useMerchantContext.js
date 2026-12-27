import { computed, reactive } from 'vue';
import { errorMessage, loadDashboard } from '../api';

const state = reactive({
    store: null,
    subscription: null,
    canOperate: false,
    session: null,
    queueCounts: {},
    orderCounts: {},
    loading: false,
    loaded: false,
    error: '',
});

let inflight = null;

async function refresh({ silent = false } = {}) {
    if (inflight) return inflight;

    if (!silent) state.loading = true;
    state.error = '';

    inflight = loadDashboard()
        .then((data) => {
            state.store = data?.store ?? null;
            state.subscription = data?.subscription ?? null;
            state.canOperate = Boolean(data?.can_operate);
            state.session = data?.queue_session ?? null;
            state.queueCounts = data?.queue_counts ?? {};
            state.orderCounts = data?.order_counts ?? {};
            state.loaded = true;
            return data;
        })
        .catch((exception) => {
            state.error = errorMessage(exception);
            return null;
        })
        .finally(() => {
            state.loading = false;
            inflight = null;
        });

    return inflight;
}

function notifySessionChanged() {
    window.dispatchEvent(new CustomEvent('merchant:session-changed'));
}

export function useMerchantContext() {
    const stats = computed(() => {
        const counts = state.queueCounts ?? {};
        const values = Object.values(counts).map((value) => Number(value) || 0);

        return {
            waiting: Number(counts.waiting) || 0,
            called: Number(counts.called) || 0,
            inService: Number(counts.in_service) || 0,
            skipped: Number(counts.skipped) || 0,
            completed: Number(counts.completed) || 0,
            cancelled: Number(counts.cancelled) || 0,
            active: (Number(counts.waiting) || 0) + (Number(counts.called) || 0) + (Number(counts.in_service) || 0) + (Number(counts.skipped) || 0),
            total: values.reduce((total, value) => total + value, 0),
        };
    });

    const storeName = computed(() => state.store?.name || 'Toko Anda');
    const hasActiveSession = computed(() => state.session?.status === 'active');
    const isOperational = computed(() => Boolean(state.store?.is_operational));
    const canOperate = computed(() => Boolean(state.canOperate));

    return {
        state,
        stats,
        storeName,
        hasActiveSession,
        isOperational,
        canOperate,
        refresh,
        notifySessionChanged,
    };
}
