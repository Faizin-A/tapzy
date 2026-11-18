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
                class="fixed inset-0 z-[60] flex items-end justify-center bg-ink/45 backdrop-blur-[2px] sm:items-center sm:p-6"
                role="dialog"
                aria-modal="true"
                aria-label="Kelola sesi antrean"
                @click.self="!busy && $emit('close')"
            >
                <div class="w-full max-w-md rounded-t-3xl bg-white p-5 shadow-float sm:rounded-3xl sm:p-6">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="merchant-eyebrow">Sesi antrean</p>
                            <h2 class="mt-1 text-xl font-extrabold tracking-tight text-ink">{{ hasActiveSession ? 'Sesi sedang aktif' : 'Sesi belum dibuka' }}</h2>
                        </div>
                        <button type="button" class="rounded-xl border border-line p-2 text-muted hover:bg-stone-50" aria-label="Tutup" :disabled="busy" @click="$emit('close')">
                            <AppIcon name="close" size="sm" />
                        </button>
                    </div>

                    <div class="mt-5 rounded-2xl bg-canvas p-4">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <p class="text-xs font-semibold text-muted">Status</p>
                                <p class="mt-0.5 inline-flex items-center gap-2 text-sm font-bold text-ink">
                                    <span class="h-2 w-2 rounded-full" :class="hasActiveSession ? 'bg-success-600' : 'bg-stone-400'" />
                                    {{ hasActiveSession ? 'Aktif' : 'Tidak aktif' }}
                                </p>
                            </div>
                            <div class="text-right">
                                <p class="text-xs font-semibold text-muted">Nomor terakhir</p>
                                <p class="mt-0.5 text-sm font-bold text-ink">{{ session?.last_queue_number ?? '—' }}</p>
                            </div>
                        </div>
                        <div v-if="session" class="mt-3 border-t border-line pt-3 text-xs text-muted">
                            <p class="font-mono text-[0.6875rem]">{{ session.session_code }}</p>
                            <p class="mt-1">Dibuka {{ formatDate(session.opened_at) }}</p>
                        </div>
                    </div>

                    <p class="mt-4 rounded-2xl border border-info-100 bg-info-50 p-3 text-xs leading-5 text-info-700">
                        <template v-if="hasActiveSession">Menutup sesi menghentikan penerimaan antrean baru. Antrean yang masih aktif tidak otomatis dibatalkan.</template>
                        <template v-else>Buka sesi untuk mulai menerima antrean pelanggan hari ini.</template>
                    </p>

                    <p v-if="error" role="alert" class="mt-3 rounded-xl border border-brand-200 bg-brand-50 p-3 text-sm text-brand-700">{{ error }}</p>

                    <div class="mt-5 grid gap-2">
                        <button v-if="!hasActiveSession" type="button" class="merchant-btn-primary w-full" :disabled="busy" :aria-busy="busy" @click="run('open')">
                            <span v-if="busy" class="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" />
                            {{ busy ? 'Membuka...' : 'Buka sesi sekarang' }}
                        </button>
                        <button v-else type="button" class="merchant-btn-secondary w-full" :disabled="busy" :aria-busy="busy" @click="run('close')">
                            <span v-if="busy" class="h-4 w-4 animate-spin rounded-full border-2 border-stone-300 border-t-stone-700" />
                            {{ busy ? 'Menutup...' : 'Tutup sesi' }}
                        </button>
                        <RouterLink to="/reset" class="merchant-btn-secondary w-full text-brand-700" @click="$emit('close')">
                            <AppIcon name="reset" size="sm" />
                            Reset & rekap harian
                        </RouterLink>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<script setup>
import { computed, onUnmounted, ref, watch } from 'vue';
import { RouterLink } from 'vue-router';
import AppIcon from './AppIcon.vue';
import { closeQueueSession, errorMessage, openQueueSession } from '../api';
import { useMerchantContext } from '../composables/useMerchantContext';
import { useToast } from '../toast';

const props = defineProps({ open: { type: Boolean, default: false } });
const emit = defineEmits(['close']);

const { state, hasActiveSession, refresh, notifySessionChanged } = useMerchantContext();
const session = computed(() => state.session);
const busy = ref(false);
const error = ref('');
const toast = useToast();

async function run(action) {
    if (busy.value) return;

    busy.value = true;
    error.value = '';

    try {
        if (action === 'open') {
            await openQueueSession();
            toast.success('Sesi antrean berhasil dibuka.');
        } else {
            await closeQueueSession();
            toast.success('Sesi antrean ditutup.');
        }

        await refresh({ silent: true });
        notifySessionChanged();
        emit('close');
    } catch (exception) {
        error.value = errorMessage(exception);
    } finally {
        busy.value = false;
    }
}

function formatDate(value) {
    return value ? new Date(value).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) : '—';
}

function onKeydown(event) {
    if (event.key === 'Escape' && props.open && !busy.value) emit('close');
}

watch(
    () => props.open,
    (open) => {
        if (open) document.addEventListener('keydown', onKeydown);
        else document.removeEventListener('keydown', onKeydown);
    },
);

onUnmounted(() => document.removeEventListener('keydown', onKeydown));
</script>
