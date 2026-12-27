import axios from 'axios';

const api = axios.create({
    baseURL: '/api/v1',
    withCredentials: true,
    headers: { Accept: 'application/json' },
    timeout: 15000,
});

export async function loadDashboard() { return (await api.get('/merchant/dashboard')).data.data; }
export async function getCurrentUser() { return (await api.get('/auth/me')).data.data; }
export async function login(payload) {
    await axios.get('/sanctum/csrf-cookie', { withCredentials: true });
    const user = (await api.post('/auth/login', payload)).data.data;
    if (user?.role !== 'merchant' || !user?.store?.id) {
        await logout();
        throw new Error('Akun ini tidak memiliki akses dashboard merchant.');
    }
    return user;
}
export async function logout() {
    await axios.get('/sanctum/csrf-cookie', { withCredentials: true });
    return api.post('/auth/logout');
}
export async function loadProfile() { return (await api.get('/merchant/profile')).data.data; }
export async function updateProfile(payload) {
    await axios.get('/sanctum/csrf-cookie', { withCredentials: true });
    return (await api.patch('/merchant/profile', payload)).data.data;
}
export async function loadAccount() { return (await api.get('/merchant/account')).data.data; }
export async function updateAccount(payload) {
    await axios.get('/sanctum/csrf-cookie', { withCredentials: true });
    return (await api.patch('/merchant/account', payload)).data.data;
}
export async function listNotifications(params = {}) { return (await api.get('/merchant/notifications', { params })).data; }
export async function markNotificationRead(id) {
    await axios.get('/sanctum/csrf-cookie', { withCredentials: true });
    const response = (await api.patch(`/merchant/notifications/${id}/read`)).data;
    return response.data ?? response;
}
export async function listProducts(params = {}) { return (await api.get('/merchant/products', { params })).data; }
export async function getProduct(id) { return (await api.get(`/merchant/products/${id}`)).data.data; }
export async function createProduct(payload) { await axios.get('/sanctum/csrf-cookie', { withCredentials: true }); return (await api.post('/merchant/products', payload)).data.data; }
export async function updateProduct(id, payload) { await axios.get('/sanctum/csrf-cookie', { withCredentials: true }); return (await api.patch(`/merchant/products/${id}`, payload)).data.data; }
export async function deleteProduct(id) { await axios.get('/sanctum/csrf-cookie', { withCredentials: true }); return api.delete(`/merchant/products/${id}`); }
export async function updateProductStatus(id, payload) { await axios.get('/sanctum/csrf-cookie', { withCredentials: true }); return (await api.patch(`/merchant/products/${id}/status`, payload)).data.data; }
export async function downloadDailyReportXlsx(params = {}) {
    const query = typeof params === 'string' ? { date: params } : { ...params };
    return (await api.get('/merchant/reports/daily/export/xlsx', { params: query, responseType: 'blob' })).data;
}

export async function downloadDailyReport(params = {}) {
    const query = typeof params === 'string' ? { date: params } : { ...params };
    return (await api.get('/merchant/reports/daily/export', { params: query, responseType: 'blob' })).data;
}

export async function loadDailyReport(params = {}) {
    const query = typeof params === 'string' ? { date: params } : { ...params };
    return (await api.get('/merchant/reports/daily', { params: query })).data.data;
}

export function dailyReportExportUrl(params = {}) {
    const query = typeof params === 'string' ? { date: params } : { ...params };
    const search = new URLSearchParams();

    Object.entries(query).forEach(([key, value]) => {
        if (value !== null && value !== undefined && value !== '') {
            search.set(key, String(value));
        }
    });

    return `/api/v1/merchant/reports/daily/export?${search.toString()}`;
}
export async function getQueueSession() { return (await api.get('/merchant/queue-session')).data.data; }
export async function openQueueSession() { await axios.get('/sanctum/csrf-cookie', { withCredentials: true }); return (await api.post('/merchant/queue-session')).data.data; }
export async function closeQueueSession() { await axios.get('/sanctum/csrf-cookie', { withCredentials: true }); return (await api.patch('/merchant/queue-session/close')).data.data; }
export async function resetQueueSession() { await axios.get('/sanctum/csrf-cookie', { withCredentials: true }); return (await api.post('/merchant/queue-session/reset')).data.data; }
export async function listQueues(params = {}) { return (await api.get('/merchant/queues', { params })).data; }
export async function createManualQueue(payload, idempotencyKey) {
    await axios.get('/sanctum/csrf-cookie', { withCredentials: true });
    return (await api.post('/merchant/queues/manual', payload, { headers: { 'Idempotency-Key': idempotencyKey } })).data.data;
}
export async function getQueue(id) { return (await api.get(`/merchant/queues/${id}`)).data.data; }
export async function updateQueueOrderPayment(id, paymentStatus) {
    await axios.get('/sanctum/csrf-cookie', { withCredentials: true });
    return (await api.patch(`/merchant/queues/${id}/order-payment`, { payment_status: paymentStatus })).data.data;
}
export async function callNextQueue() { await axios.get('/sanctum/csrf-cookie', { withCredentials: true }); return (await api.post('/merchant/queues/next/call')).data.data; }
export async function callQueue(id) { await axios.get('/sanctum/csrf-cookie', { withCredentials: true }); return (await api.post(`/merchant/queues/${id}/call`)).data.data; }
export async function startQueue(id) { await axios.get('/sanctum/csrf-cookie', { withCredentials: true }); return (await api.post(`/merchant/queues/${id}/start`)).data.data; }
export async function skipQueue(id) { await axios.get('/sanctum/csrf-cookie', { withCredentials: true }); return (await api.post(`/merchant/queues/${id}/skip`)).data.data; }
export async function cancelQueue(id) { await axios.get('/sanctum/csrf-cookie', { withCredentials: true }); return (await api.post(`/merchant/queues/${id}/cancel`)).data.data; }
export async function completeQueue(id) { await axios.get('/sanctum/csrf-cookie', { withCredentials: true }); return (await api.post(`/merchant/queues/${id}/complete`)).data.data; }
export function errorMessage(error) {
    if (error?.response?.status === 401) return 'Sesi login berakhir. Silakan login kembali.';
    if (error?.response?.status === 403) {
        const message = error.response.data?.message ?? '';
        if (message.toLowerCase().includes('subscription')) {
            return 'Subscription toko belum aktif atau sudah tidak berlaku. Periksa halaman subscription.';
        }
        if (message.toLowerCase().includes('toko')) {
            return 'Toko tidak aktif atau akses toko tidak tersedia.';
        }

        return 'Akses dashboard merchant tidak tersedia.';
    }
    if (error?.response?.status === 422) {
        const messages = Object.values(error.response.data?.errors ?? {}).flat();
        return messages[0] ?? error.response.data?.message ?? 'Periksa kembali data yang diisi.';
    }
    if (error?.response?.status === 409) return error?.response?.data?.message ?? 'Operasi sesi antrean tidak dapat dilakukan saat ini.';
    if (error?.response?.status === 404) return 'Antrean tidak ditemukan atau sudah tidak tersedia.';
    if (error?.response?.status >= 500) return 'Server sedang mengalami gangguan. Coba lagi beberapa saat.';
    if (!error?.response) return 'Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.';
    return error?.response?.data?.message ?? 'Terjadi kesalahan. Silakan coba lagi.';
}
export default api;

export async function listNfcCards(params = {}) { return (await api.get('/merchant/nfc-cards', { params })).data; }
export async function getNfcCard(id) { return (await api.get(`/merchant/nfc-cards/${id}`)).data.data; }
export async function getNfcCardQr(id) { return (await api.get(`/merchant/nfc-cards/${id}/qr`)).data.data; }
export async function listSubscriptionPlans() { return (await api.get('/merchant/subscription/plans')).data; }
export async function loadSubscription() { return (await api.get('/merchant/subscription')).data.data; }
export async function createSubscriptionPayment(payload) { await axios.get('/sanctum/csrf-cookie', { withCredentials: true }); return (await api.post('/merchant/subscription/payments', payload)).data.data; }
export async function uploadSubscriptionProof(id, formData) { await axios.get('/sanctum/csrf-cookie', { withCredentials: true }); return (await api.post(`/merchant/subscription/payments/${id}/proof`, formData)).data.data; }
export async function cancelSubscriptionPayment(id) { await axios.get('/sanctum/csrf-cookie', { withCredentials: true }); return (await api.post(`/merchant/subscription/payments/${id}/cancel`)).data.data; }
export async function listSubscriptionPayments(params = {}) { return (await api.get('/merchant/subscription/payments', { params })).data; }
