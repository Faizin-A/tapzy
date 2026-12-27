<?php

namespace App\Services\NfcCard;

use App\Models\MerchantActivationCode;
use App\Models\NfcCard;
use App\Models\Store;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class MerchantActivationCodeService
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const CODE_GROUP_LENGTH = 4;

    private const CODE_GROUPS = 6;

    private const EXPIRY_DAYS = 90;

    /** @return array{code: string, expires_at: string}|null */
    public function issueForCard(Store $store, NfcCard $card, User $issuedBy): ?array
    {
        if (! Schema::hasTable('merchant_activation_codes')
            || ! Schema::hasColumn('users', 'activation_status')
            || (int) $card->store_id !== (int) $store->getKey()
            || $card->is_active
            || ! $store->isOperational()) {
            return null;
        }

        $merchant = User::query()
            ->where('store_id', $store->getKey())
            ->where('role', 'merchant')
            ->where('is_primary', true)
            ->where('activation_status', 'pending_activation')
            ->lockForUpdate()
            ->first();

        if ($merchant === null) {
            return null;
        }
        if ($merchant->activation_expires_at !== null && $merchant->activation_expires_at->isPast()) {
            return null;
        }

        return DB::transaction(function () use ($store, $card, $merchant, $issuedBy): array {
            return $this->issueForMerchant($store, $card, $merchant, $issuedBy);
        });
    }

    /** @return array{code: string, expires_at: string} */
    public function reissueForCard(NfcCard $card, User $issuedBy): array
    {
        if (! Schema::hasTable('merchant_activation_codes')
            || ! Schema::hasColumn('users', 'activation_status')) {
            throw new RuntimeException('Skema kode aktivasi merchant belum tersedia.');
        }

        return DB::transaction(function () use ($card, $issuedBy): array {
            $lockedCard = NfcCard::withoutGlobalScopes()->whereKey($card->getKey())->lockForUpdate()->firstOrFail();
            $store = Store::query()->whereKey($lockedCard->store_id)->lockForUpdate()->firstOrFail();

            if ($lockedCard->is_active || ! $store->isOperational()) {
                throw ValidationException::withMessages([
                    'nfc_card' => 'Kode aktivasi hanya dapat diterbitkan untuk kartu pending di toko aktif.',
                ]);
            }

            $merchant = User::query()
                ->where('store_id', $store->getKey())
                ->where('role', 'merchant')
                ->where('is_primary', true)
                ->where('activation_status', 'pending_activation')
                ->lockForUpdate()
                ->first();

            if ($merchant === null || $merchant->trashed()) {
                throw ValidationException::withMessages([
                    'merchant' => 'Tidak ada akun merchant pending untuk kartu ini.',
                ]);
            }

            if ($merchant->activation_expires_at !== null && $merchant->activation_expires_at->isPast()) {
                throw ValidationException::withMessages([
                    'merchant' => 'Masa aktivasi akun merchant telah berakhir.',
                ]);
            }

            return $this->issueForMerchant($store, $lockedCard, $merchant, $issuedBy);
        });
    }

    public function consume(string $plaintext, Store $store, NfcCard $card, User $merchant): void
    {
        $pepper = $this->pepper();
        $normalized = $this->normalize($plaintext);

        if (! $this->isValidFormat($normalized)) {
            $this->rejectCode();
        }

        $code = MerchantActivationCode::query()
            ->where('code_digest', hash_hmac('sha256', $normalized, $pepper))
            ->lockForUpdate()
            ->first();

        if ($code === null
            || $code->status !== 'active'
            || $code->expires_at->isPast()
            || (int) $code->store_id !== (int) $store->getKey()
            || (int) $code->nfc_card_id !== (int) $card->getKey()
            || (int) $code->merchant_user_id !== (int) $merchant->getKey()) {
            $this->rejectCode();
        }

        $code->status = 'used';
        $code->used_at = now();
        $code->code_ciphertext = null;
        $code->save();
    }

    /** @return array{code: string, expires_at: string, requires_reissue: bool} */
    public function revealForCard(NfcCard $card): array
    {
        $code = MerchantActivationCode::query()
            ->where('nfc_card_id', $card->getKey())
            ->where('store_id', $card->store_id)
            ->where('status', 'active')
            ->lockForUpdate()
            ->latest('id')
            ->first();

        if ($code === null) {
            throw ValidationException::withMessages([
                'activation_code' => 'Tidak ada kode aktivasi aktif untuk kartu ini.',
            ]);
        }

        if ($code->expires_at->isPast()) {
            throw ValidationException::withMessages([
                'activation_code' => 'Kode sudah kedaluwarsa. Terbitkan ulang untuk membuat kode baru.',
            ]);
        }

        if ($code->code_ciphertext === null) {
            throw ValidationException::withMessages([
                'activation_code' => 'Kode lama tidak dapat dipulihkan. Terbitkan ulang untuk membuat kode yang dapat dilihat kembali.',
            ]);
        }

        try {
            $plaintext = Crypt::decryptString($code->code_ciphertext);
        } catch (DecryptException) {
            throw ValidationException::withMessages([
                'activation_code' => 'Kode tidak dapat dibuka. Terbitkan ulang untuk membuat kode baru.',
            ]);
        }

        return [
            'code' => $this->format($plaintext),
            'expires_at' => $code->expires_at->utc()->toIso8601String(),
            'requires_reissue' => false,
        ];
    }

    /** @return array{available: bool, requires_reissue: bool, expires_at: string|null} */
    public function codeStatusForCard(NfcCard $card): array
    {
        $code = MerchantActivationCode::query()
            ->where('nfc_card_id', $card->getKey())
            ->where('store_id', $card->store_id)
            ->where('status', 'active')
            ->latest('id')
            ->first();

        if ($code === null || $code->expires_at->isPast()) {
            return ['available' => false, 'requires_reissue' => false, 'expires_at' => null];
        }

        return [
            'available' => $code->code_ciphertext !== null,
            'requires_reissue' => $code->code_ciphertext === null,
            'expires_at' => $code->expires_at->utc()->toIso8601String(),
        ];
    }

    private function issueForMerchant(Store $store, NfcCard $card, User $merchant, User $issuedBy): array
    {
        $pepper = $this->pepper();

        MerchantActivationCode::query()
            ->where('merchant_user_id', $merchant->getKey())
            ->where('status', 'active')
            ->update([
                'status' => 'revoked',
                'revoked_at' => now(),
                'code_ciphertext' => null,
                'updated_at' => now(),
            ]);

        $code = $this->generate();
        $maximumExpiry = now()->addDays(self::EXPIRY_DAYS);
        $accountExpiry = $merchant->activation_expires_at;
        $expiresAt = $accountExpiry !== null && $accountExpiry->lessThan($maximumExpiry)
            ? $accountExpiry->copy()
            : $maximumExpiry;

        MerchantActivationCode::query()->create([
            'store_id' => $store->getKey(),
            'nfc_card_id' => $card->getKey(),
            'merchant_user_id' => $merchant->getKey(),
            'code_digest' => hash_hmac('sha256', $code, $pepper),
            'code_ciphertext' => Crypt::encryptString($code),
            'status' => 'active',
            'issued_at' => now(),
            'expires_at' => $expiresAt,
            'issued_by_user_id' => $issuedBy->getKey(),
        ]);

        return [
            'code' => $this->format($code),
            'expires_at' => $expiresAt->utc()->toIso8601String(),
        ];
    }

    private function generate(): string
    {
        $code = '';
        for ($index = 0; $index < self::CODE_GROUP_LENGTH * self::CODE_GROUPS; $index++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }

    private function format(string $code): string
    {
        return implode('-', str_split($code, self::CODE_GROUP_LENGTH));
    }

    private function normalize(string $code): string
    {
        return strtoupper((string) preg_replace('/[-\s]+/', '', trim($code)));
    }

    private function isValidFormat(string $code): bool
    {
        return strlen($code) === self::CODE_GROUP_LENGTH * self::CODE_GROUPS
            && strspn($code, self::ALPHABET) === strlen($code);
    }

    private function pepper(): string
    {
        $pepper = (string) config('services.tapzy.merchant_activation_pepper');
        if ($pepper === '') {
            throw new RuntimeException('TAPZY_MERCHANT_ACTIVATION_PEPPER belum dikonfigurasi.');
        }

        return $pepper;
    }

    private function rejectCode(): never
    {
        throw ValidationException::withMessages([
            'activation_code' => 'Kode verifikasi aktivasi tidak valid atau sudah kedaluwarsa.',
        ]);
    }
}
