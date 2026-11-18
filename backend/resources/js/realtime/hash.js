export async function sha256Hex(value) {
    if (!globalThis.crypto?.subtle || typeof globalThis.TextEncoder !== 'function') {
        throw new Error('Web Crypto API tidak tersedia.');
    }

    const digest = await globalThis.crypto.subtle.digest(
        'SHA-256',
        new TextEncoder().encode(value),
    );

    return Array.from(new Uint8Array(digest), (byte) => byte.toString(16).padStart(2, '0')).join('');
}
