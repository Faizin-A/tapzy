<template>
    <section class="mx-auto max-w-2xl">
        <div class="mb-4 flex items-center gap-3">
            <RouterLink to="/profile" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-line bg-white text-muted hover:bg-canvas hover:text-ink" aria-label="Kembali ke akun">
                <AppIcon name="arrow-left" size="sm" />
            </RouterLink>
            <div class="min-w-0 flex-1">
                <p class="merchant-eyebrow">AKUN</p>
                <h1 class="merchant-page-title mt-0.5">Kata sandi</h1>
            </div>
        </div>

        <div v-if="loading" class="merchant-card h-64 merchant-skeleton" />

        <div v-else-if="loadError" class="rounded-2xl border border-brand-200 bg-brand-50 p-5 text-sm text-brand-700">
            {{ loadError }}
            <button type="button" class="mt-3 font-bold underline" @click="load">Coba lagi</button>
        </div>

        <template v-else>
            <section class="merchant-card p-4 sm:p-5">
                <div class="flex items-center gap-3">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-info-50 text-info-600">
                        <AppIcon name="lock" size="md" />
                    </span>
                    <div class="min-w-0">
                        <h2 class="text-sm font-bold text-ink">Keamanan akun</h2>
                        <p class="truncate text-xs text-muted">{{ account?.username ? `@${account.username}` : 'Akun merchant' }}</p>
                    </div>
                </div>
                <p class="mt-3 rounded-xl bg-canvas p-3 text-xs leading-5 text-muted">
                    Gunakan minimal 12 karakter dengan huruf besar, huruf kecil, dan angka. Sesi perangkat lain akan dicabut setelah password diubah.
                </p>
            </section>

            <form class="mt-3 merchant-card p-4 sm:p-5" @submit.prevent="save">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-sm font-bold text-ink">Ganti password</h2>
                    <button type="button" class="flex items-center gap-1 text-xs font-bold text-muted" @click="showPasswords = !showPasswords">
                        <AppIcon :name="showPasswords ? 'eye-off' : 'eye'" size="sm" />
                        {{ showPasswords ? 'Sembunyikan' : 'Tampilkan' }}
                    </button>
                </div>

                <label class="merchant-label mt-4">
                    Password lama <span class="text-brand-600">*</span>
                    <input v-model="form.current_password" class="merchant-input" :type="showPasswords ? 'text' : 'password'" autocomplete="current-password" required :aria-invalid="Boolean(errors.current_password)">
                    <FieldError :errors="errors.current_password" />
                </label>

                <label class="merchant-label mt-3">
                    Password baru <span class="text-brand-600">*</span>
                    <input v-model="form.password" class="merchant-input" :type="showPasswords ? 'text' : 'password'" autocomplete="new-password" minlength="12" required :aria-invalid="Boolean(errors.password)">
                    <FieldError :errors="errors.password" />
                </label>

                <label class="merchant-label mt-3">
                    Konfirmasi password baru <span class="text-brand-600">*</span>
                    <input v-model="form.password_confirmation" class="merchant-input" :type="showPasswords ? 'text' : 'password'" autocomplete="new-password" minlength="12" required :aria-invalid="Boolean(errors.password_confirmation)">
                    <FieldError :errors="errors.password_confirmation" />
                </label>

                <p v-if="error" role="alert" class="mt-3 rounded-xl border border-brand-200 bg-brand-50 p-3 text-sm text-brand-700">{{ error }}</p>

                <button type="submit" class="merchant-btn-primary mt-4 w-full" :disabled="saving" :aria-busy="saving">
                    <span v-if="saving" class="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" />
                    <AppIcon v-else name="check" size="sm" :stroke-width="2.2" />
                    {{ saving ? 'Menyimpan...' : 'Simpan password baru' }}
                </button>
            </form>

            <RouterLink to="/profile" class="mt-3 flex w-full items-center justify-center rounded-2xl border border-line bg-white px-4 py-3 text-sm font-bold text-stone-700 hover:bg-canvas">
                Batal
            </RouterLink>
        </template>
    </section>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { errorMessage, loadAccount, updateAccount } from '../api';
import AppIcon from '../components/AppIcon.vue';
import FieldError from '../components/FieldError.vue';
import { useToast } from '../toast';

const toast = useToast();
const account = ref(null);
const loading = ref(true);
const saving = ref(false);
const loadError = ref('');
const error = ref('');
const errors = ref({});
const showPasswords = ref(false);
const form = reactive({ current_password: '', password: '', password_confirmation: '' });

async function load() {
    try {
        account.value = await loadAccount();
        loadError.value = '';
    } catch (exception) {
        loadError.value = errorMessage(exception);
    } finally {
        loading.value = false;
    }
}

async function save() {
    if (saving.value) return;

    saving.value = true;
    error.value = '';
    errors.value = {};

    if (form.password !== form.password_confirmation) {
        errors.value = { password_confirmation: ['Konfirmasi password tidak sama.'] };
        saving.value = false;
        return;
    }

    try {
        await updateAccount({
            name: account.value.name,
            username: account.value.username,
            email: account.value.email,
            current_password: form.current_password,
            password: form.password,
            password_confirmation: form.password_confirmation,
        });
        form.current_password = '';
        form.password = '';
        form.password_confirmation = '';
        toast.success('Password berhasil diperbarui.');
    } catch (exception) {
        errors.value = exception?.response?.data?.errors ?? {};
        error.value = Object.keys(errors.value).length ? 'Periksa data password yang diisi.' : errorMessage(exception);
        toast.error(error.value);
    } finally {
        saving.value = false;
    }
}

onMounted(load);
</script>
