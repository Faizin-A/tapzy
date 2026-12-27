import axios from 'axios';

const api = axios.create({
    baseURL: '/api/v1',
    withCredentials: true,
    headers: { Accept: 'application/json' },
    timeout: 15000,
});

async function csrf() {
    await axios.get('/sanctum/csrf-cookie', { withCredentials: true });
}

export async function getCurrentUser() {
    return (await api.get('/auth/me')).data.data;
}

export async function login(payload) {
    await csrf();
    const user = (await api.post('/auth/login', payload)).data.data;

    if (user?.role !== 'super_admin' || user?.store != null) {
        try {
            await logout();
        } catch {
            // The role check still denies this session from the admin UI.
        }
        throw new Error('Akun ini tidak memiliki akses Super Admin.');
    }

    return user;
}

export async function logout() {
    await csrf();
    return api.post('/auth/logout');
}

export async function listStores(params = {}) {
    return (await api.get('/admin/stores', { params })).data;
}
export async function getStore(id) { return (await api.get(`/admin/stores/${id}`)).data.data; }

export async function createStore(payload) {
    await csrf();
    return (await api.post('/admin/stores', payload)).data.data;
}

export async function updateStoreStatus(id, isActive) {
    await csrf();
    return (await api.patch(`/admin/stores/${id}/status`, { is_active: isActive })).data.data;
}
export async function updateStore(id, payload) { await csrf(); return (await api.patch(`/admin/stores/${id}`, payload)).data.data; }
export async function updateStoreExpiry(id, expiresAt) { await csrf(); return (await api.patch(`/admin/stores/${id}/expiry`, { expires_at: expiresAt })).data.data; }
export async function archiveStore(id) { await csrf(); return api.delete(`/admin/stores/${id}`); }
export async function permanentlyDeleteStore(id) { await csrf(); return api.delete(`/admin/stores/${id}/force`); }
export async function sendExpiryWarning(id) { await csrf(); return (await api.post(`/admin/stores/${id}/expiry-warning`)).data; }

export async function getExpiryAlerts(params = {}) {
    return (await api.get('/admin/stores/expiry-alerts', { params })).data.data;
}

export async function listNfcCards(params = {}) {
    return (await api.get('/admin/nfc-cards', { params })).data;
}

export async function createNfcCard(storeId, payload) {
    await csrf();
    return (await api.post(`/admin/stores/${storeId}/nfc-cards`, payload)).data.data;
}

export async function updateNfcCardStatus(id, isActive) {
    await csrf();
    return (await api.patch(`/admin/nfc-cards/${id}/status`, { is_active: isActive })).data.data;
}
export async function updateNfcCard(id, payload) { await csrf(); return (await api.patch(`/admin/nfc-cards/${id}`, payload)).data.data; }
export async function getNfcCard(id) { return (await api.get(`/admin/nfc-cards/${id}`)).data.data; }
export async function getNfcCardUrl(id) { return (await api.get(`/admin/nfc-cards/${id}/url`)).data.data.public_url; }
export async function reissueNfcActivationCode(id) {
    await csrf();
    return (await api.post(`/admin/nfc-cards/${id}/activation-code`)).data.data;
}
export async function getNfcActivationCodeStatus(id) {
    return (await api.get(`/admin/nfc-cards/${id}/activation-code/status`, { cache: 'no-store' })).data.data;
}
export async function revealNfcActivationCode(id) {
    return (await api.get(`/admin/nfc-cards/${id}/activation-code`, {
        cache: 'no-store',
        headers: { 'Cache-Control': 'no-store' },
    })).data.data;
}
export async function getNfcCardQr(id) { return (await api.get(`/admin/nfc-cards/${id}/qr`)).data.data; }
export async function archiveNfcCard(id) { await csrf(); return api.delete(`/admin/nfc-cards/${id}`); }
export async function permanentlyDeleteNfcCard(id) { await csrf(); return api.delete(`/admin/nfc-cards/${id}/force`); }
export async function listMerchants(params = {}) { return (await api.get('/admin/merchants', { params })).data; }
export async function createMerchant(payload) { await csrf(); return (await api.post('/admin/merchants', payload)).data.data; }
export async function updateMerchant(id, payload) { await csrf(); return (await api.patch(`/admin/merchants/${id}`, payload)).data.data; }
export async function updateMerchantStatus(id, isActive) { await csrf(); return (await api.patch(`/admin/merchants/${id}/status`, { is_active: isActive })).data.data; }
export async function setPrimaryMerchant(id) { await csrf(); return (await api.patch(`/admin/merchants/${id}/primary`)).data.data; }
export async function resetMerchantPassword(id, payload) { await csrf(); return (await api.post(`/admin/merchants/${id}/reset-password`, payload)).data; }
export async function permanentlyDeleteMerchant(id) { await csrf(); return api.delete(`/admin/merchants/${id}`); }
export async function listExpiryWarningHistory(params = {}) { return (await api.get('/admin/notifications', { params })).data; }

export function errorMessage(error) {
    if (error?.message === 'Akun ini tidak memiliki akses Super Admin.') return error.message;
    if (!error?.response) return 'Tidak dapat terhubung ke server. Periksa koneksi jaringan, lalu coba lagi.';
    if (error?.response?.status === 401) return 'Sesi login berakhir. Silakan masuk kembali.';
    if (error?.response?.status === 403) return 'Akses Super Admin tidak tersedia untuk akun ini.';
    if (error?.response?.status === 422) {
        const messages = Object.values(error.response.data?.errors ?? {}).flat();
        return messages[0] ?? error.response.data?.message ?? 'Periksa kembali data yang diisi.';
    }
    if (error?.response?.status === 409) return error.response.data?.message ?? 'Data sedang digunakan dan tidak dapat diubah.';
    if (error?.response?.status >= 500) return 'Server sedang mengalami gangguan. Data bagian ini belum dapat dimuat.';
    return error?.response?.data?.message ?? 'Permintaan tidak dapat diproses. Coba lagi.';
}

export default api;

export async function listSubscriptionPlans() { return (await api.get('/admin/subscription-plans')).data; }
export async function createSubscriptionPlan(payload) { await csrf(); return (await api.post('/admin/subscription-plans', payload)).data.data; }
export async function updateSubscriptionPlan(id, payload) { await csrf(); return (await api.patch(`/admin/subscription-plans/${id}`, payload)).data.data; }
export async function deleteSubscriptionPlan(id) { await csrf(); return api.delete(`/admin/subscription-plans/${id}`); }
export async function listSubscriptions(params = {}) { return (await api.get('/admin/subscriptions', { params })).data; }
export async function getSubscription(id) { return (await api.get(`/admin/subscriptions/${id}`)).data.data; }
export async function startTrial(storeId) { await csrf(); return (await api.post(`/admin/stores/${storeId}/trial`)).data.data; }
export async function activateSubscription(storeId, payload) { await csrf(); return (await api.post(`/admin/stores/${storeId}/subscription/activate`, payload)).data.data; }
export async function extendSubscription(id, payload) { await csrf(); return (await api.patch(`/admin/subscriptions/${id}/extend`, payload)).data.data; }
export async function suspendSubscription(id, payload) { await csrf(); return (await api.patch(`/admin/subscriptions/${id}/suspend`, payload)).data.data; }
export async function reactivateSubscription(id) { await csrf(); return (await api.patch(`/admin/subscriptions/${id}/reactivate`)).data.data; }
export async function listSubscriptionPayments(params = {}) { return (await api.get('/admin/subscription-payments', { params })).data; }
export async function getSubscriptionPayment(id) { return (await api.get(`/admin/subscription-payments/${id}`)).data.data; }
export async function approveSubscriptionPayment(id) { await csrf(); return (await api.post(`/admin/subscription-payments/${id}/approve`)).data.data; }
export async function rejectSubscriptionPayment(id, payload) { await csrf(); return (await api.post(`/admin/subscription-payments/${id}/reject`, payload)).data.data; }

export async function listNfcInventory(params = {}) { return (await api.get('/admin/nfc-inventory', { params })).data; }
export async function importNfcInventory(items) { await csrf(); return (await api.post('/admin/nfc-inventory/import', { items })).data; }
export async function replaceNfcCard(id, reason) { await csrf(); return (await api.post(`/admin/nfc-cards/${id}/replace`, { reason })).data; }
export async function listRecoveryRequests(params = {}) { return (await api.get('/admin/merchant-recovery-requests', { params })).data; }
export async function approveRecovery(id) { await csrf(); return (await api.post(`/admin/merchant-recovery-requests/${id}/approve`)).data; }
export async function rejectRecovery(id, reason) { await csrf(); return (await api.post(`/admin/merchant-recovery-requests/${id}/reject`, { reason })).data; }
