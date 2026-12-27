const MAX_PROOF_SIZE = 5 * 1024 * 1024;
const allowedExtensions = new Set(['jpg', 'jpeg', 'png', 'pdf']);
const allowedMimeTypes = new Set(['image/jpeg', 'image/png', 'application/pdf']);

export function formatProofFileSize(bytes) {
    if (bytes < 1024 * 1024) return `${Math.max(1, Math.round(bytes / 1024))} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2).replace(/0+$/, '').replace(/\.$/, '')} MB`;
}

export function describeProofFile(file) {
    const extension = file?.name?.split('.').pop()?.toLowerCase() ?? '';
    const mimeType = file?.type?.toLowerCase() ?? '';
    const type = mimeType === 'image/jpeg' || ['jpg', 'jpeg'].includes(extension)
        ? 'JPG'
        : mimeType === 'image/png' || extension === 'png'
            ? 'PNG'
            : mimeType === 'application/pdf' || extension === 'pdf'
                ? 'PDF'
                : 'Jenis file tidak dikenal';

    return {
        name: file?.name ?? '',
        size: file?.size ?? 0,
        sizeLabel: formatProofFileSize(file?.size ?? 0),
        type,
    };
}

export function validateProofFile(file) {
    if (!file) return 'Pilih file bukti pembayaran terlebih dahulu.';
    const extension = file.name?.split('.').pop()?.toLowerCase() ?? '';
    const typeAllowed = allowedMimeTypes.has(file.type?.toLowerCase() ?? '') || allowedExtensions.has(extension);

    if (!typeAllowed) return 'Format file tidak didukung. Pilih JPG, PNG, atau PDF.';
    if (file.size > MAX_PROOF_SIZE) return 'Ukuran bukti pembayaran maksimal 5 MB.';
    if (file.size === 0) return 'File bukti pembayaran kosong. Pilih file lain.';

    return null;
}
