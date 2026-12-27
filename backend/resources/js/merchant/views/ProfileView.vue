<template>
    <section class="mx-auto max-w-3xl">
        <div class="mb-4">
            <p class="merchant-eyebrow">Pengaturan akun</p>
            <h1 class="merchant-page-title mt-1">AKUN</h1>
        </div>

        <section class="relative overflow-hidden rounded-[1.5rem] bg-ink p-5 text-white shadow-float">
            <div class="pointer-events-none absolute -right-8 -top-10 h-36 w-36 rounded-full bg-brand-600/35 blur-2xl" />
            <div class="relative flex items-start gap-3">
                <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-white/10 text-lg font-black">TZ</span>
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2">
                        <h2 class="truncate text-lg font-extrabold tracking-tight">{{ profile?.name || storeName }}</h2>
                        <span class="shrink-0 rounded-full px-2 py-0.5 text-[0.625rem] font-bold" :class="profile?.is_operational && profile?.can_operate ? 'bg-success-600 text-white' : 'bg-warning-600 text-white'">
                            {{ !profile?.is_operational ? 'Tutup' : profile?.can_operate ? 'Buka' : 'Terkunci' }}
                        </span>
                    </div>
                    <p class="mt-1 truncate text-xs text-white/55">{{ account?.name || 'Merchant' }} · @{{ account?.username || '—' }}</p>
                    <p class="mt-2 line-clamp-2 text-xs leading-5 text-white/65">{{ profile?.address || 'Lokasi toko belum diisi.' }}</p>
                </div>
            </div>
        </section>

        <div class="mt-4 grid gap-2.5 sm:grid-cols-2">
            <RouterLink to="/profile/store" class="merchant-card flex items-center gap-3 p-3.5 transition hover:border-stone-300">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600"><AppIcon name="store" size="md" /></span>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-bold text-ink">Profil toko</p>
                    <p class="truncate text-xs text-muted">Nama, lokasi, Maps, waktu layanan</p>
                </div>
                <AppIcon name="chevron-right" size="sm" class="text-stone-400" />
            </RouterLink>

            <RouterLink to="/subscription" class="merchant-card flex items-center gap-3 p-3.5 transition hover:border-stone-300">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-warning-50 text-warning-700"><AppIcon name="wallet" size="md" /></span>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-bold text-ink">Langganan</p>
                    <p class="truncate text-xs text-muted">Status, invoice, pembayaran, dan riwayat</p>
                </div>
                <AppIcon name="chevron-right" size="sm" class="text-stone-400" />
            </RouterLink>

            <RouterLink to="/profile/password" class="merchant-card flex items-center gap-3 p-3.5 transition hover:border-stone-300">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-info-50 text-info-600"><AppIcon name="lock" size="md" /></span>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-bold text-ink">Kata sandi</p>
                    <p class="truncate text-xs text-muted">Ganti password akun merchant</p>
                </div>
                <AppIcon name="chevron-right" size="sm" class="text-stone-400" />
            </RouterLink>

            <RouterLink to="/products" class="merchant-card flex items-center gap-3 p-3.5 transition hover:border-stone-300">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-success-50 text-success-700"><AppIcon name="bag" size="md" /></span>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-bold text-ink">Daftar menu</p>
                    <p class="truncate text-xs text-muted">Atur produk, harga, dan ketersediaan</p>
                </div>
                <AppIcon name="chevron-right" size="sm" class="text-stone-400" />
            </RouterLink>

            <RouterLink to="/notifications" class="merchant-card flex items-center gap-3 p-3.5 transition hover:border-stone-300">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-cyan-50 text-cyan-700"><AppIcon name="bell" size="md" /></span>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-bold text-ink">Notifikasi</p>
                    <p class="truncate text-xs text-muted">{{ unreadCount ? `${unreadCount} belum dibaca` : 'Tidak ada yang belum dibaca' }}</p>
                </div>
                <span v-if="unreadCount" class="flex h-5 min-w-5 items-center justify-center rounded-full bg-brand-600 px-1.5 text-[0.625rem] font-extrabold text-white">{{ unreadCount }}</span>
                <AppIcon v-else name="chevron-right" size="sm" class="text-stone-400" />
            </RouterLink>
        </div>

        <section class="mt-4 merchant-card p-4">
            <div class="flex items-center gap-2">
                <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-canvas text-stone-500"><AppIcon name="info" size="sm" /></span>
                <h2 class="text-sm font-bold text-ink">Informasi akun</h2>
            </div>
            <dl class="mt-3 divide-y divide-line text-sm">
                <div class="flex items-center justify-between gap-4 py-2.5">
                    <dt class="text-muted">Nama akun</dt>
                    <dd class="truncate text-right font-semibold text-ink">{{ account?.name || '—' }}</dd>
                </div>
                <div class="flex items-center justify-between gap-4 py-2.5">
                    <dt class="text-muted">Username</dt>
                    <dd class="truncate text-right font-semibold text-ink">@{{ account?.username || '—' }}</dd>
                </div>
                <div class="flex items-center justify-between gap-4 py-2.5">
                    <dt class="text-muted">Email</dt>
                    <dd class="truncate text-right font-semibold text-ink">{{ account?.email || '—' }}</dd>
                </div>
                <div class="flex items-center justify-between gap-4 py-2.5">
                    <dt class="text-muted">Toko</dt>
                    <dd class="truncate text-right font-semibold text-ink">{{ account?.store_name || profile?.name || '—' }}</dd>
                </div>
            </dl>
        </section>

        <section class="mt-4 rounded-2xl border border-info-100 bg-info-50 p-4">
            <div class="flex items-start gap-2.5">
                <AppIcon name="link" size="sm" class="mt-0.5 shrink-0 text-info-600" />
                <div>
                    <h2 class="text-sm font-bold text-info-700">Link toko & kartu NFC</h2>
                    <p class="mt-1 text-xs leading-5 text-info-700/75">Link NFC/QR dikelola oleh admin TAPZY. Hubungi admin untuk penggantian kartu atau perubahan link toko.</p>
                </div>
            </div>
        </section>

        <section class="mt-3 rounded-2xl border border-line bg-white p-4">
            <div class="flex items-start gap-2.5">
                <AppIcon name="lock" size="sm" class="mt-0.5 shrink-0 text-stone-500" />
                <div>
                    <h2 class="text-sm font-bold text-ink">Lupa password?</h2>
                    <p class="mt-1 text-xs leading-5 text-muted">Reset password hanya dapat dilakukan oleh admin TAPZY. Siapkan nama toko dan username Anda saat menghubungi admin.</p>
                </div>
            </div>
        </section>

        <button type="button" class="mt-3 flex w-full items-center justify-center gap-2 rounded-2xl border border-brand-200 bg-white px-4 py-3 text-sm font-bold text-brand-700 hover:bg-brand-50 disabled:opacity-55" :disabled="signingOut" @click="signOut">
            <AppIcon name="logout" size="sm" />
            {{ signingOut ? 'Keluar...' : 'Keluar dari akun' }}
        </button>
        <p class="mt-5 text-center text-[0.6875rem] text-muted">TAPZY Merchant · v1.0</p>
    </section>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import { errorMessage, listNotifications, loadAccount, loadProfile, logout } from '../api';
import AppIcon from '../components/AppIcon.vue';
import { useMerchantContext } from '../composables/useMerchantContext';
import { useToast } from '../toast';

const router = useRouter();
const toast = useToast();
const { storeName, refresh } = useMerchantContext();
const profile = ref(null);
const account = ref(null);
const unreadCount = ref(0);
const signingOut = ref(false);

async function load() {
    try {
        const [profileData, accountData, notifications] = await Promise.all([
            loadProfile(),
            loadAccount(),
            listNotifications().catch(() => null),
        ]);
        profile.value = profileData;
        account.value = accountData;
        unreadCount.value = notifications?.unread_count ?? 0;
    } catch (exception) {
        toast.error(errorMessage(exception));
    }
}

async function signOut() {
    if (signingOut.value) return;

    signingOut.value = true;

    try {
        await logout();
        await router.replace({ name: 'merchant-login' });
    } catch (exception) {
        toast.error(errorMessage(exception));
    } finally {
        signingOut.value = false;
    }
}

onMounted(() => {
    refresh({ silent: true });
    load();
});
</script>
