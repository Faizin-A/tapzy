<template>
    <section>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div><p class="text-sm font-medium text-muted">TAPZY / Admin</p><h1 class="mt-1 text-2xl font-bold">Kartu NFC</h1><p class="mt-2 text-sm text-muted">Terbitkan kartu dan kelola statusnya.</p></div>
            <button class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white" @click="toggleForm">{{ showForm ? 'Tutup form' : 'Terbitkan kartu' }}</button>
        </div>

        <aside v-if="oneTimeUrl" class="mt-5 rounded-xl border border-warning-300 bg-warning-50 p-4 text-warning-800">
            <h2 class="font-semibold">URL kartu baru — tampil sekali</h2>
            <p class="mt-1 text-sm">Simpan URL ini di tempat aman sekarang. Token tidak dapat diminta ulang setelah halaman ditutup.</p>
            <code class="mt-3 block overflow-x-auto rounded-lg border border-warning-200 bg-white p-3 text-xs">{{ oneTimeUrl }}</code>
            <div class="mt-3 flex flex-wrap items-center gap-3">
                <button class="rounded-lg bg-warning-700 px-3 py-2 text-sm font-semibold text-white" @click="copyUrl">{{ copied ? 'Tersalin' : 'Salin URL' }}</button>
                <button
                    v-if="isNfcSupported"
                    class="rounded-lg bg-brand-600 px-3 py-2 text-sm font-semibold text-white"
                    :disabled="isWritingToChip"
                    @click="writeUrlToChip(oneTimeUrl)"
                >
                    {{ isWritingToChip ? 'Menulis ke chip…' : 'Tulis ulang ke Chip NFC' }}
                </button>
                <button
                    class="rounded-lg border border-warning-800 px-3 py-2 text-sm font-semibold"
                    :disabled="generatingQr"
                    @click="generateQr(oneTimeCard.id)"
                >
                    {{ generatingQr ? 'Membuat QR…' : (oneTimeQrCode ? 'Regenerate QR' : 'Generate QR') }}
                </button>
                <span v-if="oneTimeCard" class="text-xs">{{ oneTimeCard.is_active ? 'Kartu aktif.' : 'Aktifkan kartu setelah URL disimpan.' }}</span>
                <button v-if="oneTimeCard && !oneTimeCard.is_active" class="rounded-lg border border-warning-800 px-3 py-2 text-sm font-semibold" :disabled="activating" @click="activateIssuedCard">{{ activating ? 'Mengaktifkan…' : 'Aktifkan kartu' }}</button>
            </div>
            <div v-if="oneTimeQrCode" class="mt-4 flex flex-col items-center gap-2 rounded-lg border border-warning-200 bg-white p-4">
                <img :src="oneTimeQrCode" alt="QR Code" class="h-48 w-48" />
                <button class="rounded-lg bg-brand-600 px-3 py-2 text-sm font-semibold text-white" @click="downloadQr(oneTimeQrCode, oneTimeCard?.label ?? 'kartu')">Download QR (PNG)</button>
            </div>
            <p v-if="nfcWriteStatus" class="mt-2 text-xs font-bold text-brand-700">{{ nfcWriteStatus }}</p>
            <p v-if="qrStatus" class="mt-2 text-xs font-bold text-brand-700">{{ qrStatus }}</p>
        </aside>

        <aside v-if="oneTimeActivationCode" class="mt-3 rounded-xl border border-rose-300 bg-rose-50 p-4 text-rose-900">
            <h2 class="font-bold">Kode aktivasi rahasia merchant</h2>
            <p class="mt-1 text-sm leading-5">Serahkan kode ini kepada pemilik melalui kanal terpisah dari URL/QR NFC. Selama masih aktif, Super Admin dapat melihatnya kembali dari Detail Kartu. Jangan tulis atau cetak kode pada kartu maupun QR.</p>
            <code class="mt-3 block overflow-x-auto rounded-lg border border-rose-200 bg-white p-3 text-center font-mono text-lg font-extrabold tracking-[0.12em]">{{ oneTimeActivationCode }}</code>
            <div class="mt-3 flex flex-wrap items-center gap-3">
                <button class="rounded-lg bg-rose-700 px-3 py-2 text-sm font-semibold text-white" @click="copyActivationCode">{{ activationCodeCopied ? 'Tersalin' : 'Salin kode untuk diserahkan terpisah' }}</button>
                <span v-if="oneTimeActivationExpiresAt" class="text-xs">Berlaku sampai {{ formatDate(oneTimeActivationExpiresAt) }}</span>
            </div>
        </aside>

        <aside v-if="retrievedUrl" class="mt-5 rounded-xl border border-info-300 bg-info-50 p-4 text-info-900">
            <h2 class="font-semibold">URL kartu {{ selectedCard?.label }}</h2>
            <code class="mt-3 block overflow-x-auto rounded-lg border border-info-200 bg-white p-3 text-xs">{{ retrievedUrl }}</code>
            <div class="mt-3 flex flex-wrap gap-2">
                <button class="rounded-lg bg-info-700 px-3 py-2 text-sm font-semibold text-white" @click="copyRetrievedUrl">{{ retrievedCopied ? 'Tersalin' : 'Salin URL' }}</button>
                <button
                    v-if="isNfcSupported"
                    class="rounded-lg bg-brand-600 px-3 py-2 text-sm font-semibold text-white"
                    :disabled="isWritingToChip"
                    @click="writeUrlToChip(retrievedUrl)"
                >
                    {{ isWritingToChip ? 'Menulis ke chip…' : 'Tulis ke Chip NFC' }}
                </button>
                <button
                    class="rounded-lg border border-info-800 px-3 py-2 text-sm font-semibold"
                    :disabled="generatingQr"
                    @click="generateQr(selectedCard?.id)"
                >
                    {{ generatingQr ? 'Membuat QR…' : 'Generate QR' }}
                </button>
                <button class="rounded-lg border border-info-800 px-3 py-2 text-sm" @click="retrievedUrl = ''">Tutup</button>
            </div>
            <div v-if="retrievedQrCode" class="mt-4 flex flex-col items-center gap-2 rounded-lg border border-info-200 bg-white p-4">
                <img :src="retrievedQrCode" alt="QR Code" class="h-48 w-48" />
                <button class="rounded-lg bg-brand-600 px-3 py-2 text-sm font-semibold text-white" @click="downloadQr(retrievedQrCode, selectedCard?.label ?? 'kartu')">Download QR (PNG)</button>
            </div>
            <p v-if="nfcWriteStatus" class="mt-2 text-xs font-bold text-info-800">{{ nfcWriteStatus }}</p>
            <p v-if="qrStatus" class="mt-2 text-xs font-bold text-info-800">{{ qrStatus }}</p>
        </aside>

        <form v-if="editingCard" class="mt-5 grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2" @submit.prevent="saveCard">
            <h2 class="font-semibold sm:col-span-2">Edit {{ editingCard.label }}</h2>
            <label class="text-sm font-medium">Label<input v-model.trim="editForm.label" class="mt-1 block w-full rounded-lg border border-line px-3 py-2" maxlength="100" required></label>
            <label class="text-sm font-medium">Jenis kartu<select v-model="editForm.type" class="mt-1 block w-full rounded-lg border border-line px-3 py-2"><option value="table">Meja</option><option value="queue_kiosk">Kiosk antrean</option><option value="counter">Konter</option></select></label>
            <div class="flex gap-2 sm:col-span-2"><button class="rounded-lg bg-brand-600 px-4 py-2 text-sm text-white" :disabled="editingSaving">{{ editingSaving ? 'Menyimpan…' : 'Simpan' }}</button><button type="button" class="rounded-lg border px-4 py-2 text-sm" @click="editingCard = null">Batal</button></div>
        </form>

        <aside v-if="selectedCard" class="mt-5 rounded-xl border border-line bg-white p-5">
            <h2 class="font-semibold">Detail kartu: {{ selectedCard.label }}</h2>
            <p class="mt-2 text-sm text-muted">Toko {{ storeName(selectedCard.store_id) }} · {{ typeName(selectedCard.type) }} · {{ selectedCard.is_active ? 'Aktif' : 'Nonaktif' }}</p>
            <p class="mt-1 text-xs text-muted">Diterbitkan {{ formatDate(selectedCard.created_at) }} · Diaktifkan {{ formatDate(selectedCard.activated_at) }} · Terakhir digunakan {{ formatDate(selectedCard.last_used_at) }}</p>
            <div class="mt-3 flex flex-wrap gap-2">
                <button v-if="activationCodeStatus?.available" type="button" class="rounded-lg border border-rose-300 px-3 py-2 text-sm font-semibold text-rose-800 hover:bg-rose-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500" :disabled="revealingActivationCode" @click="revealActivationCode(selectedCard)">{{ revealingActivationCode ? 'Memuat kode…' : 'Lihat Kode' }}</button>
                <button v-if="!selectedCard.is_active" class="rounded-lg border border-rose-300 px-3 py-2 text-sm font-semibold text-rose-800" :disabled="reissuingActivationCode" @click="issueActivationCode(selectedCard)">{{ reissuingActivationCode ? 'Menerbitkan…' : 'Terbitkan ulang kode aktivasi' }}</button>
                <button class="rounded-lg border px-3 py-2 text-sm" @click="selectedCard = null">Tutup detail</button>
            </div>
            <p v-if="activationCodeStatus?.requires_reissue" class="mt-3 rounded-lg bg-warning-50 p-3 text-sm text-warning-900">Kode ini diterbitkan sebelum fitur pemulihan tersedia dan tidak dapat dilihat kembali. Terbitkan ulang untuk menggantinya.</p>
        </aside>

        <dialog ref="activationCodeDialog" class="w-[min(92vw,34rem)] rounded-2xl border border-rose-200 bg-white p-0 text-ink shadow-2xl backdrop:bg-ink/60" aria-labelledby="activation-code-title" @close="closeActivationCode">
            <div class="p-5 sm:p-6">
                <p class="text-xs font-extrabold uppercase tracking-[0.12em] text-rose-700">Informasi rahasia</p>
                <h2 id="activation-code-title" class="mt-1 text-lg font-extrabold">Kode aktivasi merchant</h2>
                <p class="mt-2 text-sm leading-5 text-muted">Gunakan hanya untuk merchant yang sesuai dan sampaikan melalui kanal terpisah dari URL NFC. Jangan kirim ke chat atau pihak yang tidak berwenang.</p>
                <code class="mt-4 block overflow-x-auto rounded-xl border border-rose-200 bg-rose-50 p-4 text-center font-mono text-lg font-extrabold tracking-[0.12em] text-rose-900">{{ revealedActivationCode }}</code>
                <p v-if="activationCodeExpiresAt" class="mt-2 text-xs text-muted">Berlaku sampai {{ formatDate(activationCodeExpiresAt) }}</p>
                <div class="mt-5 flex flex-wrap justify-end gap-2">
                    <button type="button" class="rounded-lg border border-line px-3 py-2 text-sm font-semibold hover:bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500" @click="activationCodeDialog?.close()">Tutup dan hapus kode</button>
                    <button type="button" class="rounded-lg bg-rose-700 px-3 py-2 text-sm font-semibold text-white hover:bg-rose-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500" @click="copyActivationCode(revealedActivationCode)">{{ activationCodeCopied ? 'Tersalin' : 'Salin kode' }}</button>
                </div>
            </div>
        </dialog>

        <form v-if="showForm" class="mt-5 grid gap-4 rounded-xl border border-line bg-white p-5 shadow-sm sm:grid-cols-2" @submit.prevent="submit">
            <label class="text-sm font-medium sm:col-span-2">Toko<select v-model.number="form.store_id" class="mt-1 block w-full rounded-lg border border-line px-3 py-2 font-normal outline-none focus:border-brand-500" required><option disabled value="">Pilih toko</option><option v-for="store in stores" :key="store.id" :value="store.id" :disabled="!canIssueNfcCardForStore(store)">{{ store.store_code }} · {{ store.name }}{{ nfcStoreAvailabilityLabel(store) }}</option></select><span v-if="selectedStoreExpiryNotice" class="mt-1 block text-xs text-amber-700">{{ selectedStoreExpiryNotice }}</span></label>
            <div class="sm:col-span-2">
                <div class="flex items-center justify-between gap-2">
                    <label class="text-sm font-medium">UID chip</label>
                    <div class="flex items-center gap-1.5">
                        <label v-if="isNfcSupported" class="flex items-center gap-1 text-xs text-muted cursor-pointer select-none">
                            <input v-model="autoWriteNfc" type="checkbox" class="rounded border-line text-brand-600 focus:ring-brand-500">
                            Auto-tulis URL
                        </label>
                        <button
                            v-if="isNfcSupported"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-xs font-semibold transition"
                            :class="isScanningNfc ? 'border-rose-300 bg-rose-50 text-rose-700' : 'border-brand-300 bg-brand-50 text-brand-700 hover:bg-brand-100'"
                            @click="toggleNfcScan"
                        >
                            <span v-if="isScanningNfc" class="h-2 w-2 animate-ping rounded-full bg-rose-500" />
                            <span v-else class="h-2 w-2 rounded-full bg-brand-500" />
                            {{ isScanningNfc ? 'Batal' : (autoWriteNfc ? '1-Tap Terbitkan & Tulis' : 'Scan UID saja') }}
                        </button>
                    </div>
                </div>
                <div class="mt-1 flex gap-2">
                    <input
                        v-model.trim="form.card_uid"
                        class="block w-full rounded-lg border border-line px-3 py-2 font-mono font-normal outline-none focus:border-brand-500"
                        autocomplete="off"
                        required
                        maxlength="100"
                        placeholder="Contoh: 04:5A:82:1A atau tempel chip NFC"
                    >
                </div>
                <p v-if="nfcScanStatus" class="mt-1.5 text-xs font-medium" :class="isScanningNfc ? 'text-brand-600 font-semibold' : 'text-muted'">
                    {{ nfcScanStatus }}
                </p>
            </div>
            <label class="text-sm font-medium">Label<input v-model.trim="form.label" class="mt-1 block w-full rounded-lg border border-line px-3 py-2 font-normal outline-none focus:border-brand-500" required maxlength="100" placeholder="Contoh: Meja 1"></label>
            <label class="text-sm font-medium">Jenis kartu<select v-model="form.type" class="mt-1 block w-full rounded-lg border border-line px-3 py-2 font-normal outline-none focus:border-brand-500"><option value="table">Meja</option><option value="queue_kiosk">Kiosk antrean</option><option value="counter">Konter</option></select></label>
            <p class="text-xs text-muted sm:col-span-2">Kartu baru dibuat nonaktif. URL publik hanya diterima sekali dari backend dan hanya disimpan sementara di halaman ini.</p>
            <p v-if="formError" role="alert" class="rounded-lg bg-rose-50 p-3 text-sm text-rose-700 sm:col-span-2">{{ formError }}</p>
            <div class="flex gap-2 sm:col-span-2"><button class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white disabled:opacity-60" :disabled="saving || stores.length === 0">{{ saving ? 'Menerbitkan…' : 'Terbitkan kartu' }}</button><button type="button" class="rounded-lg border px-4 py-2 text-sm" @click="closeForm">Batal</button></div>
        </form>

        <p v-if="error" role="alert" class="mt-5 rounded-lg bg-rose-50 p-3 text-sm text-rose-700">{{ error }}</p>
        <div class="mt-5 overflow-hidden rounded-xl border border-line bg-white shadow-sm">
            <div class="flex flex-wrap gap-3 border-b border-line p-4">
                <select v-model="storeFilter" class="min-w-48 flex-1 rounded-lg border border-line px-3 py-2 text-sm"><option value="">Semua toko</option><option v-for="store in stores" :key="store.id" :value="String(store.id)">{{ store.name }}</option></select>
                <button class="rounded-lg border border-line px-4 py-2 text-sm" @click="loadCards">Muat ulang</button>
            </div>
            <div v-if="loading" class="p-8 text-center text-sm text-muted">Memuat kartu…</div>
            <div v-else-if="cards.length === 0" class="p-8 text-center text-sm text-muted">Belum ada kartu NFC untuk filter ini.</div>
            <div v-else class="divide-y divide-stone-100">
                <article v-for="card in cards" :key="card.id" class="flex flex-wrap items-center justify-between gap-4 p-4 sm:px-5">
                    <div class="min-w-48"><h2 class="font-semibold text-ink">{{ card.label }}</h2><p class="mt-1 text-xs text-muted">{{ storeName(card.store_id) }} · {{ typeName(card.type) }} · UID ••••{{ String(card.card_uid).slice(-4) }}</p><p class="mt-1 text-xs text-muted">Dibuat {{ formatDate(card.created_at) }}</p></div>
                    <div class="flex flex-wrap items-center gap-2"><span class="rounded-full px-2.5 py-1 text-xs font-medium" :class="card.is_active ? 'bg-success-50 text-success-800' : 'bg-canvas text-muted'">{{ card.is_active ? 'Aktif' : 'Nonaktif' }}</span><button class="rounded-lg border border-line px-3 py-2 text-xs" :disabled="busyId === card.id" @click="showDetails(card)">Detail</button><button class="rounded-lg border border-info-300 px-3 py-2 text-xs" :disabled="busyId === card.id" @click="retrieveUrl(card)">Lihat URL</button><button class="rounded-lg border border-line px-3 py-2 text-xs" @click="beginEdit(card)">Edit</button><button class="rounded-lg border border-line px-3 py-2 text-xs font-medium" :disabled="busyId === card.id" @click="toggle(card)">{{ busyId === card.id ? 'Memproses…' : card.is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button><button class="rounded-lg border border-line px-3 py-2 text-xs" :disabled="busyId === card.id" @click="archive(card)">Arsipkan</button><button class="rounded-lg border border-rose-300 px-3 py-2 text-xs text-rose-700" :disabled="busyId === card.id" @click="forceDelete(card)">Hapus permanen</button></div>
                </article>
            </div>
        </div>
    </section>
</template>

<script setup>
import { computed, nextTick, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { archiveNfcCard, createNfcCard, errorMessage, getNfcActivationCodeStatus, getNfcCard, getNfcCardQr, getNfcCardUrl, listNfcCards, listStores, permanentlyDeleteNfcCard, reissueNfcActivationCode, revealNfcActivationCode as revealActivationCodeRequest, updateNfcCard, updateNfcCardStatus } from '../api';
import { canIssueNfcCardForStore, nfcStoreAvailabilityLabel } from '../nfcStoreAvailability';

const loading = ref(true);
const saving = ref(false);
const activating = ref(false);
const copied = ref(false);
const error = ref('');
const formError = ref('');
const stores = ref([]);
const cards = ref([]);
const storeFilter = ref('');
const showForm = ref(false);
const busyId = ref(null);
const oneTimeUrl = ref('');
const oneTimeCard = ref(null);
const oneTimeQrCode = ref('');
const oneTimeActivationCode = ref('');
const oneTimeActivationExpiresAt = ref(null);
const activationCodeCopied = ref(false);
const reissuingActivationCode = ref(false);
const revealingActivationCode = ref(false);
const activationCodeStatus = ref(null);
const revealedActivationCode = ref('');
const activationCodeExpiresAt = ref(null);
const activationCodeDialog = ref(null);
const retrievedUrl = ref('');
const retrievedQrCode = ref('');
const retrievedCopied = ref(false);
const selectedCard = ref(null);
const editingCard = ref(null);
const editingSaving = ref(false);
const generatingQr = ref(false);
const qrStatus = ref('');
const editForm = reactive({ label: '', type: 'table' });
const form = reactive({ store_id: '', card_uid: '', label: '', type: 'table' });
const selectedStoreExpiryNotice = computed(() => {
    const store = stores.value.find((item) => Number(item.id) === Number(form.store_id));
    return store?.is_expired ? 'Expiry tanggal hanya untuk peringatan dan reporting; Store aktif tetap dapat menerima kartu NFC.' : '';
});

// Web NFC scanning state
const isNfcSupported = ref(typeof window !== 'undefined' && 'NDEFReader' in window);
const isScanningNfc = ref(false);
const autoWriteNfc = ref(true);
const isWritingToChip = ref(false);
const nfcScanStatus = ref('');
const nfcWriteStatus = ref('');
let nfcAbortController = null;

async function writeUrlToChip(targetUrl) {
    if (!isNfcSupported.value || !targetUrl) return false;
    isWritingToChip.value = true;
    nfcWriteStatus.value = 'Mempersiapkan penulisan... Tempelkan chip NFC ke HP.';

    try {
        const ndef = new window.NDEFReader();
        await ndef.write({
            records: [
                {
                    recordType: 'url',
                    data: targetUrl,
                },
            ],
        });

        nfcWriteStatus.value = 'Berhasil menulis URL toko ke chip NFC!';
        if (typeof navigator !== 'undefined' && typeof navigator.vibrate === 'function') {
            navigator.vibrate([100, 50, 100]);
        }
        return true;
    } catch (err) {
        if (err.name === 'NotAllowedError') {
            nfcWriteStatus.value = 'Izin NFC ditolak untuk menulis chip.';
        } else {
            nfcWriteStatus.value = `Gagal menulis ke chip: ${err.message || 'Pastikan chip ditempel dengan stabil.'}`;
        }
        return false;
    } finally {
        isWritingToChip.value = false;
    }
}

async function startNfcScan() {
    if (!isNfcSupported.value) {
        nfcScanStatus.value = 'Perangkat atau browser ini tidak mendukung Web NFC.';
        return;
    }

    if (autoWriteNfc.value) {
        if (!form.store_id) {
            formError.value = 'Pilih toko terlebih dahulu sebelum memulai 1-Tap Terbitkan & Tulis.';
            return;
        }
        if (!form.label) {
            formError.value = 'Isi label terlebih dahulu sebelum memulai 1-Tap Terbitkan & Tulis.';
            return;
        }
    }

    formError.value = '';

    try {
        nfcAbortController = new AbortController();
        const ndef = new window.NDEFReader();
        await ndef.scan({ signal: nfcAbortController.signal });

        isScanningNfc.value = true;
        nfcScanStatus.value = autoWriteNfc.value
            ? '1-Tap Aktif: Tempelkan chip NFC ke HP dan tahan sebentar...'
            : 'Sensor NFC aktif. Silakan tempelkan chip/kartu ke belakang HP...';

        ndef.addEventListener('reading', async (event) => {
            const rawSerial = event.serialNumber;
            if (!rawSerial) {
                nfcScanStatus.value = 'Kartu terbaca tetapi nomor serial (UID) tidak ditemukan.';
                return;
            }

            const scannedUid = rawSerial.toUpperCase();
            form.card_uid = scannedUid;
            nfcScanStatus.value = `Kartu terdeteksi: ${scannedUid}`;

            if (typeof navigator !== 'undefined' && typeof navigator.vibrate === 'function') {
                navigator.vibrate(80);
            }

            stopNfcScan();

            if (autoWriteNfc.value && form.store_id && form.label) {
                await executeOneTapIssueAndWrite(scannedUid);
            }
        });

        ndef.addEventListener('readingerror', () => {
            nfcScanStatus.value = 'Gagal membaca kartu. Pastikan chip ditempel dengan stabil.';
        });
    } catch (err) {
        isScanningNfc.value = false;
        if (err.name === 'NotAllowedError') {
            nfcScanStatus.value = 'Izin NFC ditolak oleh browser/pengguna.';
        } else if (err.name === 'NotSupportedError') {
            nfcScanStatus.value = 'NFC tidak tersedia atau dinonaktifkan di HP.';
        } else if (err.name !== 'AbortError') {
            nfcScanStatus.value = `Gagal mengaktifkan NFC: ${err.message || 'Kesalahan sensor'}`;
        }
    }
}

async function executeOneTapIssueAndWrite(cardUid) {
    saving.value = true;
    formError.value = '';
    nfcScanStatus.value = `Mendaftarkan kartu ${cardUid} ke server...`;

    try {
        const created = await createNfcCard(form.store_id, {
            card_uid: cardUid,
            label: form.label,
            type: form.type,
        });

        if (!/^[A-Za-z0-9]{40}$/.test(created?.public_token ?? '')) {
            throw new Error('Token kartu tidak diterima dari server.');
        }

        // Always construct clean public store URL: https://[domain]/t/[public_token]
        const storePublicUrl = new URL(`/t/${created.public_token}`, window.location.origin).toString();
        oneTimeUrl.value = storePublicUrl;
        oneTimeCard.value = created;
        oneTimeActivationCode.value = created.activation_code ?? '';
        oneTimeActivationExpiresAt.value = created.activation_code_expires_at ?? null;

        nfcScanStatus.value = `Menulis URL toko (${storePublicUrl}) ke chip NFC... Tetap tempelkan chip!`;

        const writeSuccess = await writeUrlToChip(storePublicUrl);

        try {
            const updated = await updateNfcCardStatus(created.id, true);
            oneTimeCard.value = updated;
        } catch {
            // Keep going even if status update fails; card is still created
        }

        await loadCards();

        if (writeSuccess) {
            nfcScanStatus.value = `Selesai! Kartu ${form.label} aktif & URL toko berhasil ditulis ke chip.`;
            form.card_uid = '';
            form.label = '';
            showForm.value = false;
        } else {
            nfcScanStatus.value = `Kartu terdaftar di server, tetapi penulisan URL ke chip gagal. Gunakan tombol 'Tulis ulang' di atas.`;
        }
    } catch (err) {
        formError.value = errorMessage(err);
        nfcScanStatus.value = `Gagal: ${formError.value}`;
    } finally {
        saving.value = false;
    }
}

function stopNfcScan() {
    if (nfcAbortController) {
        nfcAbortController.abort();
        nfcAbortController = null;
    }
    isScanningNfc.value = false;
}

function toggleNfcScan() {
    if (isScanningNfc.value) {
        stopNfcScan();
        nfcScanStatus.value = '';
    } else {
        startNfcScan();
    }
}

function toggleForm() {
    if (showForm.value) {
        closeForm();
    } else {
        showForm.value = true;
    }
}

function closeForm() {
    stopNfcScan();
    nfcScanStatus.value = '';
    showForm.value = false;
}

async function loadStores() {
    try {
        const result = await listStores({ per_page: 100 });
        stores.value = result.data ?? [];
    } catch (failure) { error.value = errorMessage(failure); }
}

async function loadCards() {
    loading.value = true;
    error.value = '';
    try {
        const result = await listNfcCards({ store_id: storeFilter.value || undefined, per_page: 100 });
        cards.value = result.data ?? [];
    } catch (failure) { error.value = errorMessage(failure); }
    finally { loading.value = false; }
}

async function submit() {
    saving.value = true;
    formError.value = '';
    oneTimeUrl.value = '';
    oneTimeCard.value = null;
    oneTimeQrCode.value = '';
    oneTimeActivationCode.value = '';
    oneTimeActivationExpiresAt.value = null;
    qrStatus.value = '';
    copied.value = false;
    try {
        const created = await createNfcCard(form.store_id, { card_uid: form.card_uid, label: form.label, type: form.type });
        if (!/^[A-Za-z0-9]{40}$/.test(created?.public_token ?? '')) throw new Error('Token kartu tidak diterima. Hubungi administrator sebelum meninggalkan halaman.');
        oneTimeUrl.value = new URL(`/t/${created.public_token}`, window.location.origin).toString();
        oneTimeCard.value = created;
        oneTimeActivationCode.value = created.activation_code ?? '';
        oneTimeActivationExpiresAt.value = created.activation_code_expires_at ?? null;
        form.card_uid = '';
        form.label = '';
        showForm.value = false;
        await loadCards();
    } catch (failure) { formError.value = errorMessage(failure); }
    finally { saving.value = false; }
}

async function issueActivationCode(card) {
    if (!card?.id || reissuingActivationCode.value) return;
    if (!window.confirm(`Terbitkan ulang kode aktivasi untuk ${card.label}? Kode sebelumnya langsung tidak berlaku. Kode baru dapat dilihat kembali selama masih aktif.`)) return;
    reissuingActivationCode.value = true;
    error.value = '';
    try {
        const result = await reissueNfcActivationCode(card.id);
        activationCodeStatus.value = { available: true, requires_reissue: false, expires_at: result.expires_at };
        await openActivationCode(result.activation_code, result.expires_at);
    } catch (failure) {
        error.value = errorMessage(failure);
    } finally {
        reissuingActivationCode.value = false;
    }
}

async function revealActivationCode(card) {
    if (!card?.id || revealingActivationCode.value) return;
    revealingActivationCode.value = true;
    error.value = '';
    try {
        const result = await revealActivationCodeRequest(card.id);
        await openActivationCode(result.activation_code, result.expires_at);
    } catch (failure) {
        error.value = errorMessage(failure);
        try { activationCodeStatus.value = await getNfcActivationCodeStatus(card.id); } catch { /* Keep the reveal error visible. */ }
    } finally {
        revealingActivationCode.value = false;
    }
}

async function openActivationCode(code, expiresAt) {
    revealedActivationCode.value = code;
    activationCodeExpiresAt.value = expiresAt ?? null;
    activationCodeCopied.value = false;
    await nextTick();
    if (!activationCodeDialog.value?.open) activationCodeDialog.value?.showModal();
}

function closeActivationCode() {
    revealedActivationCode.value = '';
    activationCodeExpiresAt.value = null;
    activationCodeCopied.value = false;
}

async function copyActivationCode(value = oneTimeActivationCode.value) {
    try {
        await navigator.clipboard.writeText(value);
        activationCodeCopied.value = true;
        window.setTimeout(() => { activationCodeCopied.value = false; }, 2500);
    } catch {
        error.value = 'Clipboard tidak tersedia. Salin kode dari kotak secara manual.';
    }
}

async function generateQr(cardId) {
    if (!cardId) return;
    generatingQr.value = true;
    qrStatus.value = '';
    try {
        const result = await getNfcCardQr(cardId);
        const dataUri = result?.data_uri ?? '';
        if (!dataUri) throw new Error('QR code tidak diterima dari server.');

        if (oneTimeCard.value?.id === cardId) {
            oneTimeQrCode.value = dataUri;
        }
        if (selectedCard.value?.id === cardId) {
            retrievedQrCode.value = dataUri;
        }
        qrStatus.value = 'QR code berhasil dibuat.';
    } catch (failure) {
        qrStatus.value = errorMessage(failure);
    } finally {
        generatingQr.value = false;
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
            a.download = `${filename || 'qr-code'}.png`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(url);
        }, 'image/png');
    } catch {
        error.value = 'Gagal mengunduh QR code.';
    }
}

async function activateIssuedCard() {
    if (!oneTimeCard.value || !window.confirm(`Aktifkan kartu ${oneTimeCard.value.label}?`)) return;
    activating.value = true;
    formError.value = '';
    try {
        const updated = await updateNfcCardStatus(oneTimeCard.value.id, true);
        oneTimeCard.value = updated;
        cards.value = cards.value.map((card) => card.id === updated.id ? updated : card);
    } catch (failure) { formError.value = errorMessage(failure); }
    finally { activating.value = false; }
}

async function copyUrl() {
    try {
        await navigator.clipboard.writeText(oneTimeUrl.value);
        copied.value = true;
        window.setTimeout(() => { copied.value = false; }, 2500);
    } catch { error.value = 'Clipboard tidak tersedia. Salin URL dari kotak secara manual.'; }
}

async function showDetails(card) {
    activationCodeStatus.value = null;
    try {
        selectedCard.value = await getNfcCard(card.id);
        activationCodeStatus.value = await getNfcActivationCodeStatus(card.id);
    }
    catch (failure) { error.value = errorMessage(failure); }
}

async function retrieveUrl(card) {
    busyId.value = card.id;
    error.value = '';
    retrievedQrCode.value = '';
    qrStatus.value = '';
    try { selectedCard.value = card; retrievedUrl.value = await getNfcCardUrl(card.id); retrievedCopied.value = false; }
    catch (failure) { error.value = errorMessage(failure); retrievedUrl.value = ''; }
    finally { busyId.value = null; }
}

async function copyRetrievedUrl() {
    try { await navigator.clipboard.writeText(retrievedUrl.value); retrievedCopied.value = true; }
    catch { error.value = 'Clipboard tidak tersedia. Salin URL dari kotak secara manual.'; }
}

function beginEdit(card) { editingCard.value = card; editForm.label = card.label; editForm.type = card.type; }
async function saveCard() {
    editingSaving.value = true;
    try { const updated = await updateNfcCard(editingCard.value.id, { ...editForm }); cards.value = cards.value.map((c) => c.id === updated.id ? updated : c); selectedCard.value = updated; editingCard.value = null; }
    catch (failure) { error.value = errorMessage(failure); }
    finally { editingSaving.value = false; }
}

async function archive(card) {
    if (!window.confirm(`Arsipkan kartu ${card.label}? URL publiknya tidak lagi berfungsi.`)) return;
    busyId.value = card.id;
    try { await archiveNfcCard(card.id); await loadCards(); if (selectedCard.value?.id === card.id) selectedCard.value = null; }
    catch (failure) { error.value = errorMessage(failure); }
    finally { busyId.value = null; }
}

async function forceDelete(card) {
    if (!window.confirm(`Hapus permanen kartu ${card.label}? Histori antrean/order yang mereferensikannya akan membuat tindakan ini ditolak.`)) return;
    busyId.value = card.id;
    try { await permanentlyDeleteNfcCard(card.id); await loadCards(); }
    catch (failure) { error.value = errorMessage(failure); }
    finally { busyId.value = null; }
}

async function toggle(card) {
    const next = !card.is_active;
    if (!window.confirm(`${next ? 'Aktifkan' : 'Nonaktifkan'} kartu ${card.label}?${next ? '' : ' Tautan pelanggan dari kartu ini tidak akan berfungsi.'}`)) return;
    busyId.value = card.id;
    error.value = '';
    try {
        const updated = await updateNfcCardStatus(card.id, next);
        cards.value = cards.value.map((item) => item.id === card.id ? updated : item);
    } catch (failure) { error.value = errorMessage(failure); }
    finally { busyId.value = null; }
}

function storeName(id) { return stores.value.find((store) => store.id === id)?.name ?? `Toko #${id}`; }
function typeName(type) { return ({ table: 'Meja', queue_kiosk: 'Kiosk antrean', counter: 'Konter' })[type] ?? type; }
function formatDate(value) { return value ? new Date(value).toLocaleDateString('id-ID') : '—'; }

watch(storeFilter, loadCards);
onMounted(async () => { await loadStores(); await loadCards(); });
onUnmounted(() => { stopNfcScan(); });
</script>
