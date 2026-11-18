export function normalizeWhatsAppNumber(value) {
    if (typeof value !== 'string') return null;

    const input = value.trim();
    const explicitInternational = input.startsWith('+') || input.startsWith('00');
    let digits = input.replace(/\D/g, '');

    if (input.startsWith('00')) digits = digits.slice(2);
    if (!digits) return null;

    if (digits.startsWith('62')) {
        // Keep an existing Indonesian country code as-is.
    } else if (digits.startsWith('0')) {
        if (!digits.startsWith('08')) return null;
        digits = `62${digits.slice(1)}`;
    } else if (!explicitInternational && digits.startsWith('8')) {
        digits = `62${digits}`;
    } else if (!explicitInternational) {
        return null;
    }

    if (!/^[1-9]\d{7,14}$/.test(digits)) return null;
    if (digits.startsWith('62') && !/^628[1-9]\d{7,11}$/.test(digits)) return null;

    return digits;
}

export function whatsappUrl(phone, message) {
    const number = normalizeWhatsAppNumber(phone);
    if (!number || typeof message !== 'string' || message.trim() === '') return null;

    return `https://wa.me/${number}?text=${encodeURIComponent(message)}`;
}
