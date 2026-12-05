export const QUEUE_STATUS_LABELS = {
    waiting: 'Menunggu',
    called: 'Dipanggil',
    in_service: 'Sedang dilayani',
    skipped: 'Dilewati',
    completed: 'Selesai',
    cancelled: 'Dibatalkan',
};

const STATUS_CLASSES = {
    waiting: 'bg-info-50 text-info-700 ring-info-200',
    called: 'bg-cyan-50 text-cyan-700 ring-cyan-200',
    in_service: 'bg-cyan-50 text-cyan-700 ring-cyan-200',
    skipped: 'bg-warning-50 text-warning-700 ring-warning-200',
    completed: 'bg-success-50 text-success-700 ring-success-200',
    cancelled: 'bg-rose-50 text-rose-700 ring-rose-200',
};

const ACTIONS = {
    waiting: [
        { key: 'call', label: 'Panggil', tone: 'neutral' },
        { key: 'cancel', label: 'Batalkan', tone: 'danger' },
    ],
    skipped: [
        { key: 'call', label: 'Panggil kembali', tone: 'neutral' },
    ],
    called: [
        { key: 'start', label: 'Mulai dilayani', tone: 'primary' },
        { key: 'skip', label: 'Lewati', tone: 'neutral' },
        { key: 'cancel', label: 'Batal', tone: 'danger' },
    ],
    in_service: [
        { key: 'complete', label: 'Selesai', tone: 'primary' },
        { key: 'skip', label: 'Lewati', tone: 'neutral' },
        { key: 'cancel', label: 'Batal', tone: 'danger' },
    ],
};

const ACTION_CLASSES = {
    primary: 'bg-brand-600 text-white hover:bg-brand-700 disabled:opacity-50',
    danger: 'border border-rose-200 text-rose-700 hover:bg-rose-50 disabled:opacity-50',
    neutral: 'border border-stone-300 text-stone-700 hover:bg-stone-50 disabled:opacity-50',
};

const ACTION_SUCCESS_MESSAGES = {
    call: (number) => `Antrean ${number} berhasil dipanggil.`,
    start: (number) => `Antrean ${number} mulai dilayani.`,
    skip: (number) => `Antrean ${number} dilewati.`,
    cancel: (number) => `Antrean ${number} dibatalkan.`,
    complete: (number) => `Antrean ${number} selesai.`,
    next: () => 'Antrean berikutnya berhasil dipanggil.',
};

export function queueStatusLabel(status) {
    return QUEUE_STATUS_LABELS[status] ?? status;
}

export function queueStatusClass(status) {
    return STATUS_CLASSES[status] ?? 'bg-stone-100 text-stone-700 ring-stone-200';
}

export function queueActions(status) {
    return ACTIONS[status] ?? [];
}

export function orderPaymentStatusLabel(status) {
    return status === 'paid' ? 'SUDAH BAYAR' : 'BELUM BAYAR';
}

export function queueActionClass(tone) {
    return ACTION_CLASSES[tone] ?? ACTION_CLASSES.neutral;
}

export function queueActionSuccessMessage(key, queue) {
    const formatter = ACTION_SUCCESS_MESSAGES[key];
    if (!formatter) return 'Aksi antrean berhasil.';

    return formatter(queue?.formatted_number ?? 'tersebut');
}

export function formatCurrency(value) {
    const number = Number(value ?? 0);
    if (!Number.isFinite(number)) return 'Rp 0';

    return `Rp ${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(number)}`;
}
