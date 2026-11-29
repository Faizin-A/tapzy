<template>
    <section class="mx-auto max-w-2xl">
        <div class="mb-4 flex items-center gap-3">
            <RouterLink to="/profile" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-line bg-white text-muted hover:bg-canvas hover:text-ink" aria-label="Kembali ke akun">
                <AppIcon name="arrow-left" size="sm" />
            </RouterLink>
            <div class="min-w-0 flex-1">
                <p class="merchant-eyebrow">AKUN</p>
                <h1 class="merchant-page-title mt-0.5">Profil toko</h1>
            </div>
        </div>

        <div v-if="loading" class="space-y-3">
            <div class="merchant-card h-40 merchant-skeleton" />
            <div class="merchant-card h-56 merchant-skeleton" />
        </div>

        <div v-else-if="loadError && !profile" class="rounded-2xl border border-brand-200 bg-brand-50 p-5 text-sm text-brand-700">
            <p>{{ loadError }}</p>
            <button type="button" class="mt-3 font-bold underline" @click="load">Coba lagi</button>
        </div>

        <form v-else class="space-y-3" @submit.prevent="save">
            <section class="merchant-card p-4 sm:p-5">
                <div class="flex items-center gap-2">
                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-brand-50 text-brand-600"><AppIcon name="store" size="sm" /></span>
                    <div>
                        <h2 class="text-sm font-bold text-ink">Identitas toko</h2>
                        <p class="text-xs text-muted">Informasi yang dilihat pelanggan.</p>
                    </div>
                </div>

                <label class="merchant-label mt-4">
                    Nama toko <span class="text-brand-600">*</span>
                    <input v-model="form.name" class="merchant-input" required maxlength="150" :aria-invalid="Boolean(fieldErrors.name)">
                    <FieldError :errors="fieldErrors.name" />
                </label>

                <label class="merchant-label mt-3">
                    Deskripsi
                    <textarea v-model="form.description" class="merchant-input min-h-24 resize-y" rows="3" maxlength="5000" placeholder="Ceritakan singkat tentang toko Anda"></textarea>
                    <FieldError :errors="fieldErrors.description" />
                </label>

                <label class="merchant-label mt-3">
                    Telepon toko
                    <input v-model="form.phone" class="merchant-input" maxlength="30" inputmode="tel" placeholder="08xxxxxxxxxx" :aria-invalid="Boolean(fieldErrors.phone)">
                    <FieldError :errors="fieldErrors.phone" />
                </label>
            </section>

            <section class="merchant-card p-4 sm:p-5">
                <div class="flex items-center gap-2">
                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-info-50 text-info-600"><AppIcon name="link" size="sm" /></span>
                    <div>
                        <h2 class="text-sm font-bold text-ink">Lokasi &amp; layanan</h2>
                        <p class="text-xs text-muted">Alamat, Maps, dan estimasi waktu.</p>
                    </div>
                </div>

                <label class="merchant-label mt-4">
                    Alamat / lokasi
                    <textarea v-model="form.address" class="merchant-input min-h-20 resize-y" rows="2" maxlength="1000" placeholder="Alamat lengkap toko"></textarea>
                    <FieldError :errors="fieldErrors.address" />
                </label>

                <label class="merchant-label mt-3">
                    Link Google Maps
                    <input v-model="form.google_maps_url" class="merchant-input" type="url" placeholder="https://maps.google.com/..." :aria-invalid="Boolean(fieldErrors.google_maps_url)">
                    <FieldError :errors="fieldErrors.google_maps_url" />
                </label>

                <div class="mt-3 grid grid-cols-2 gap-3">
                    <label class="merchant-label">
                        Waktu layanan (menit)
                        <input v-model.number="form.avg_service_time" class="merchant-input" type="number" min="1" max="240" required :aria-invalid="Boolean(fieldErrors.avg_service_time)">
                        <FieldError :errors="fieldErrors.avg_service_time" />
                    </label>
                    <label class="merchant-label">
                        Prefix antrean
                        <input v-model="form.queue_prefix" class="merchant-input uppercase" required maxlength="5" :aria-invalid="Boolean(fieldErrors.queue_prefix)">
                        <FieldError :errors="fieldErrors.queue_prefix" />
                    </label>
                </div>

                <label class="merchant-label mt-3">
                    Mode toko
                    <select v-model="form.ordering_mode" class="merchant-input" required :aria-invalid="Boolean(fieldErrors.ordering_mode)">
                        <option value="queue_and_order">Antrean dan pesanan</option>
                        <option value="queue_only">Antrean saja</option>
                    </select>
                    <FieldError :errors="fieldErrors.ordering_mode" />
                </label>
            </section>

            <p v-if="error" role="alert" class="rounded-2xl border border-brand-200 bg-brand-50 p-3 text-sm text-brand-700">{{ error }}</p>

            <section class="merchant-card p-4 sm:p-5">
                <div class="flex items-center gap-2">
                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-success-50 text-success-700"><AppIcon name="qr" size="sm" /></span>
                    <div>
                        <h2 class="text-sm font-bold text-ink">Kartu NFC &amp; QR Code</h2>
                        <p class="text-xs text-muted">Kartu NFC dan QR code untuk akses toko oleh pelanggan.</p>
                    </div>
                </div>

                <div v-if="nfcLoading" class="mt-4 text-center text-sm text-muted">Memuat kartu NFC…</div>

                <div v-else-if="!nfcCard" class="mt-4 rounded-2xl border border-dashed border-line bg-canvas p-5 text-center">
                    <p class="text-sm font-bold text-ink">Belum ada kartu NFC</p>
                    <p class="mt-1 text-xs text-muted">Hubungi admin untuk menerbitkan kartu NFC/QR untuk toko Anda.</p>
                </div>

                <div v-else class="mt-4 space-y-3">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-bold text-ink">{{ nfcCard.label }}</p>
                            <p class="text-xs text-muted">{{ nfcCard.is_active ? 'Aktif' : 'Menunggu aktivasi' }}</p>
                        </div>
                        <span class="rounded-full px-2.5 py-1 text-xs font-medium" :class="nfcCard.is_active ? 'bg-success-50 text-success-800' : 'bg-warning-100 text-warning-800'">
                            {{ nfcCard.is_active ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>

                    <div v-if="!nfcCard.is_active" class="rounded-2xl border border-warning-200 bg-warning-50 p-4">
                        <p class="text-sm font-bold text-warning-800">Kartu menunggu aktivasi</p>
                        <p class="mt-1 text-xs text-warning-700">
                            Lengkapi profil toko (minimal nama toko) terlebih dahulu, lalu aktifkan kartu.
                        </p>
                        <button
                            v-if="isProfileComplete"
                            class="mt-3 merchant-btn-primary w-full"
                            :disabled="activating"
                            @click="activateCard"
                        >
                            {{ activating ? 'Mengaktifkan…' : 'Aktifkan Kartu' }}
                        </button>
                        <p v-else class="mt-2 text-xs text-warning-600">
                            Lengkapi nama toko terlebih dahulu untuk mengaktifkan kartu.
                        </p>
                    </div>

                    <div v-if="nfcCard.is_active && qrCode" class="flex flex-col items-center gap-3 rounded-2xl border border-line bg-canvas p-4">
                        <img :src="qrCode" alt="QR Code Toko" class="h-48 w-48 rounded-lg border border-line bg-white p-2" />
                        <p v-if="nfcCard.label" class="text-xs font-bold text-ink">{{ nfcCard.label }}</p>
                        <p class="text-xs text-muted text-center">Cetak QR code ini dan tempel di meja atau konter. Pelanggan dapat memindai untuk mengakses toko Anda.</p>
                        <button class="merchant-btn-primary" @click="downloadQr(qrCode, nfcCard.label || 'qr-toko')">Download QR (PNG)</button>
                    </div>

                    <div v-if="nfcCard.is_active && !qrCode && !qrLoading" class="text-center text-sm text-muted">
                        QR code sedang dimuat…
                    </div>
                </div>
            </section>

            <button type="submit" class="merchant-btn-primary w-full" :disabled="saving" :aria-busy="saving">
                <span v-if="saving" class="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" />
                <AppIcon v-else name="check" size="sm" :stroke-width="2.2" />
                {{ saving ? 'Menyimpan...' : 'Simpan perubahan' }}
            </button>
        </form>
    </section>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { activateNfcCard, errorMessage, getNfcCardQr, listNfcCards, loadProfile, updateProfile } from '../api';
import AppIcon from '../components/AppIcon.vue';
import FieldError from '../components/FieldError.vue';
import { useMerchantContext } from '../composables/useMerchantContext';
import { toProfilePayload } from '../profilePayload';
import { useToast } from '../toast';

const toast = useToast();
const { refresh } = useMerchantContext();
const profile = ref(null);
const loading = ref(true);
const saving = ref(false);
const error = ref('');
const loadError = ref('');
const fieldErrors = ref({});
const form = reactive({ name: '', description: '', phone: '', address: '', google_maps_url: '', avg_service_time: 10, queue_prefix: '', ordering_mode: 'queue_and_order' });

const nfcCard = ref(null);
const nfcLoading = ref(true);
const qrCode = ref('');
const qrLoading = ref(true);
const activating = ref(false);

const isProfileComplete = computed(() => {
    return (form.name ?? '').trim() !== '';
});

function setForm(value) {
    profile.value = value;
    Object.assign(form, toProfilePayload(value));
}

async function load() {
    try {
        setForm(await loadProfile());
        loadError.value = '';
    } catch (exception) {
        loadError.value = errorMessage(exception);
    } finally {
        loading.value = false;
    }
}

async function loadNfcCard() {
    nfcLoading.value = true;
    nfcCard.value = null;
    try {
        const result = await listNfcCards({ per_page: 1 });
        const cards = result?.data ?? [];
        if (cards.length > 0) {
            nfcCard.value = cards[0];
            if (nfcCard.value.is_active) {
                await loadQrCode(nfcCard.value.id);
            }
        }
    } catch {
        nfcCard.value = null;
    } finally {
        nfcLoading.value = false;
    }
}

async function loadQrCode(cardId) {
    qrLoading.value = true;
    qrCode.value = '';
    try {
        const result = await getNfcCardQr(cardId);
        qrCode.value = result?.data_uri ?? '';
    } catch {
        qrCode.value = '';
    } finally {
        qrLoading.value = false;
    }
}

async function activateCard() {
    if (!nfcCard.value || !isProfileComplete.value) return;
    activating.value = true;
    error.value = '';
    try {
        const updated = await activateNfcCard(nfcCard.value.id);
        nfcCard.value = updated;
        if (updated.is_active) {
            await loadQrCode(updated.id);
        }
        toast.success('Kartu NFC berhasil diaktifkan.');
    } catch (exception) {
        error.value = errorMessage(exception);
        toast.error(error.value);
    } finally {
        activating.value = false;
    }
}

async function save() {
    if (saving.value) return;
    saving.value = true;
    error.value = '';
    fieldErrors.value = {};

    try {
        setForm(await updateProfile(toProfilePayload(form)));
        toast.success('Profil toko berhasil disimpan.');
        await refresh({ silent: true });
    } catch (exception) {
        fieldErrors.value = exception?.response?.data?.errors ?? {};
        error.value = Object.keys(fieldErrors.value).length ? 'Periksa kolom yang ditandai.' : errorMessage(exception);
        toast.error(error.value);
    } finally {
        saving.value = false;
    }
}

async function downloadQr(dataUri, filename) {
    if (!dataUri) return;
    try {
        const img = new Image();
        img.crossOrigin = 'anonymous';
        await new Promise((resolve, reject) => {
            img.onload = resolve;
            img.onerror = reject;
            img.src = dataUri;
        });

        const canvas = document.createElement('canvas');
        canvas.width = 300;
        canvas.height = 300;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, 300, 300);
        ctx.drawImage(img, 0, 0, 300, 300);

        canvas.toBlob((blob) => {
            if (!blob) return;
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = (filename || 'qr-code') + '.png';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(url);
        }, 'image/png');
    } catch {
        error.value = 'Gagal mengunduh QR code.';
    }
}

onMounted(() => {
    load();
    loadNfcCard();
});
</script>
