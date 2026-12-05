<?php

namespace App\Services\Platform;

use App\Models\ActivationCode;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class MerchantActivationService
{
    public function __construct(private readonly ActivationCodeService $codes, private readonly AuditLogService $audit) {}

    public function activate(string $plaintext, array $data): User
    {
        return DB::transaction(function () use ($plaintext, $data): User {
            $code = ActivationCode::query()->where('digest', $this->codes->digest($plaintext))->lockForUpdate()->first();
            if ($code === null || $code->status !== 'active' || $code->expires_at->isPast()) {
                throw ValidationException::withMessages(['code' => 'Kode aktivasi tidak valid atau sudah kedaluwarsa.']);
            }
            $user = User::query()->whereKey($code->item()->value('merchant_user_id'))->lockForUpdate()->firstOrFail();
            if (! $user->isPendingActivation()) {
                throw ValidationException::withMessages(['code' => 'Akun ini sudah diaktivasi.']);
            }
            $user->name = $data['name'];
            $user->username = $data['username'];
            $user->email = $data['email'] ?? null;
            $user->password = Hash::make($data['password']);
            $user->activation_status = 'active';
            $user->activated_at = now();
            $user->save();
            $store = $user->store()->lockForUpdate()->firstOrFail();
            $store->fill(array_filter([
                'name' => $data['store_name'] ?? null,
                'phone' => $data['store_phone'] ?? null,
                'address' => $data['store_address'] ?? null,
            ], static fn ($value) => $value !== null));
            $store->save();
            $item = $code->item()->with('card')->firstOrFail();
            if ($item->card !== null) {
                $item->card->update(['is_active' => true, 'activated_at' => now(), 'deactivated_at' => null]);
            }
            $code->status = 'used';
            $code->used_at = now();
            $code->save();
            $this->audit->recordMerchant('merchant.activated', $user, $user, [], ['activation_status' => 'active', 'activated_at' => $user->activated_at?->utc()->toIso8601String()]);

            return $user->fresh();
        });
    }
}
