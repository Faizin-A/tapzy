<?php

namespace App\Services\Merchant;

use App\Models\NfcCard;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\NfcCard\MerchantActivationCodeService;
use App\Services\NfcCard\NfcTokenGenerator;
use App\Services\Subscription\SubscriptionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class MerchantNfcActivationService
{
    public function __construct(
        private readonly NfcTokenGenerator $tokenGenerator,
        private readonly AuditLogService $audit,
        private readonly SubscriptionService $subscriptions,
        private readonly MerchantActivationCodeService $activationCodes,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function activate(string $token, string $activationCode, array $data): User
    {
        if (! preg_match('/^[A-Za-z0-9]{40}$/', $token)) {
            throw ValidationException::withMessages(['token' => 'Token kartu tidak valid.']);
        }

        return DB::transaction(function () use ($token, $activationCode, $data): User {
            $card = NfcCard::withoutGlobalScopes()
                ->with('store')
                ->where('public_token_hash', $this->tokenGenerator->hash($token))
                ->lockForUpdate()
                ->first();

            if ($card === null || $card->trashed() || $card->is_active) {
                throw ValidationException::withMessages(['token' => 'Kartu tidak tersedia untuk aktivasi.']);
            }

            $store = $card->store;
            if ($store === null || $store->trashed() || ! $store->is_active) {
                throw ValidationException::withMessages(['token' => 'Toko belum dapat diaktivasi.']);
            }

            $merchant = User::withTrashed()
                ->where('store_id', $store->getKey())
                ->where('role', 'merchant')
                ->where('is_primary', true)
                ->lockForUpdate()
                ->first();

            if ($merchant === null || ! $merchant->isPendingActivation()) {
                throw ValidationException::withMessages(['token' => 'Akun merchant tidak tersedia untuk aktivasi.']);
            }

            $this->activationCodes->consume($activationCode, $store, $card, $merchant);

            if ($merchant->activation_expires_at !== null && $merchant->activation_expires_at->isPast()) {
                throw ValidationException::withMessages(['token' => 'Masa aktivasi akun merchant telah berakhir.']);
            }

            $usernameTaken = User::withTrashed()
                ->where('store_id', $store->getKey())
                ->whereRaw('LOWER(username) = ?', [mb_strtolower($data['username'])])
                ->where($merchant->getKeyName(), '<>', $merchant->getKey())
                ->exists();

            if ($usernameTaken) {
                throw ValidationException::withMessages(['username' => 'Username sudah digunakan di toko ini.']);
            }

            $oldUser = [
                'activation_status' => $merchant->activation_status,
                'username' => $merchant->username,
            ];

            $merchant->name = $data['name'];
            $merchant->username = $data['username'];
            $merchant->password = Hash::make($data['password']);
            $merchant->activation_status = 'active';
            $merchant->activated_at = now();
            $merchant->save();

            $store->fill([
                'name' => $data['store_name'],
                'phone' => $data['store_phone'] ?? null,
                'address' => $data['store_address'] ?? null,
                'google_maps_url' => $data['google_maps_url'] ?? null,
            ]);
            $store->save();

            $card->forceFill([
                'is_active' => true,
                'activated_at' => now(),
                'deactivated_at' => null,
            ])->save();

            $this->subscriptions->startTrial($store, $merchant);

            $this->audit->recordMerchant(
                'merchant.nfc_activated',
                $merchant,
                $merchant,
                $oldUser,
                ['activation_status' => 'active', 'activated_at' => $merchant->activated_at->utc()->toIso8601String()],
            );

            return $merchant->fresh();
        });
    }
}
