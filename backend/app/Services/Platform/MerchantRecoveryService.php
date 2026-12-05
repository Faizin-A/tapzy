<?php

namespace App\Services\Platform;

use App\Models\MerchantRecoveryRequest;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Auth\UserSessionRevocationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MerchantRecoveryService
{
    public const TTL_HOURS = 24;

    public function __construct(
        private readonly AuditLogService $audit,
        private readonly UserSessionRevocationService $sessions,
    ) {}

    /** @return array{request: MerchantRecoveryRequest, token: string} */
    public function createRequest(User $merchant, ?string $ip = null, ?string $agent = null): array
    {
        if ($merchant->role !== 'merchant' || $merchant->trashed() || $merchant->store_id === null) {
            throw ValidationException::withMessages(['user' => 'Akun merchant tidak dapat mengajukan recovery.']);
        }

        $token = $this->generateToken();
        $request = DB::transaction(function () use ($merchant, $token, $ip, $agent): MerchantRecoveryRequest {
            $locked = User::query()->whereKey($merchant->id)->lockForUpdate()->firstOrFail();
            MerchantRecoveryRequest::query()
                ->where('user_id', $locked->id)
                ->where('status', 'pending')
                ->update(['status' => 'expired', 'updated_at' => now()]);

            $recovery = MerchantRecoveryRequest::create([
                'user_id' => $locked->id,
                'token_digest' => $this->digest($token),
                'status' => 'pending',
                'issued_at' => now(),
                'expires_at' => now()->addHours(self::TTL_HOURS),
            ]);
            $this->audit->recordMerchant('merchant.recovery_requested', $locked, $locked, [], [
                'recovery_request_id' => $recovery->id,
                'expires_at' => $recovery->expires_at->utc()->toIso8601String(),
                'delivery' => 'external_operational_channel_required',
            ], $ip, $agent);

            return $recovery;
        });

        return ['request' => $request, 'token' => $token];
    }

    public function approve(MerchantRecoveryRequest $recovery, User $actor, ?string $ip = null, ?string $agent = null): MerchantRecoveryRequest
    {
        return DB::transaction(function () use ($recovery, $actor, $ip, $agent): MerchantRecoveryRequest {
            $locked = MerchantRecoveryRequest::query()->whereKey($recovery->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending' || $locked->expires_at->isPast()) {
                throw ValidationException::withMessages(['recovery' => 'Permintaan recovery sudah tidak pending atau kedaluwarsa.']);
            }
            $locked->update(['status' => 'approved', 'approved_by_user_id' => $actor->id]);
            $this->audit->recordPlatform('merchant.recovery_approved', MerchantRecoveryRequest::class, $locked->id, $actor, [], [
                'user_id' => $locked->user_id,
                'request_id' => $locked->id,
            ], $ip, $agent);

            return $locked->fresh();
        });
    }

    public function reject(MerchantRecoveryRequest $recovery, string $reason, User $actor, ?string $ip = null, ?string $agent = null): MerchantRecoveryRequest
    {
        return DB::transaction(function () use ($recovery, $reason, $actor, $ip, $agent): MerchantRecoveryRequest {
            $locked = MerchantRecoveryRequest::query()->whereKey($recovery->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['recovery' => 'Permintaan recovery sudah diproses.']);
            }
            $locked->update(['status' => 'rejected', 'approved_by_user_id' => $actor->id, 'rejection_reason' => $reason]);
            $this->audit->recordPlatform('merchant.recovery_rejected', MerchantRecoveryRequest::class, $locked->id, $actor, [], [
                'user_id' => $locked->user_id,
                'request_id' => $locked->id,
                'reason' => $reason,
            ], $ip, $agent);

            return $locked->fresh();
        });
    }

    public function complete(string $token, string $password, ?string $ip = null, ?string $agent = null): User
    {
        $user = DB::transaction(function () use ($token, $password, $ip, $agent): User {
            $request = MerchantRecoveryRequest::query()->where('token_digest', $this->digest($token))->lockForUpdate()->first();
            if ($request === null || $request->status !== 'approved' || $request->expires_at->isPast()) {
                throw ValidationException::withMessages(['token' => 'Token recovery tidak valid, belum disetujui, atau sudah kedaluwarsa.']);
            }
            $user = User::query()->whereKey($request->user_id)->lockForUpdate()->firstOrFail();
            if ($user->trashed() || $user->role !== 'merchant') {
                throw ValidationException::withMessages(['token' => 'Akun merchant tidak tersedia.']);
            }
            $user->password = Hash::make($password);
            $user->save();
            $request->update(['status' => 'used', 'used_at' => now()]);
            $this->audit->recordMerchant('merchant.recovery_completed', $user, $user, [], [
                'recovery_request_id' => $request->id,
            ], $ip, $agent);

            return $user->fresh();
        });

        return $this->sessions->rotateCredentials($user, null);
    }

    public function digest(string $token): string
    {
        $pepper = (string) config('services.tapzy.recovery_pepper');
        if ($pepper === '') {
            throw new \RuntimeException('TAPZY_RECOVERY_PEPPER belum dikonfigurasi.');
        }

        return hash_hmac('sha256', $token, $pepper);
    }

    private function generateToken(): string
    {
        return Str::upper(bin2hex(random_bytes(32)));
    }
}
