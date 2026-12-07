<?php

namespace App\Services\Platform;

use App\Models\AuditLog;
use App\Models\MerchantRecoveryRequest;
use App\Models\Store;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Auth\UserSessionRevocationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MerchantRecoveryService
{
    public const REQUEST_TTL_HOURS = 24;

    public const DEFAULT_TOKEN_TTL_MINUTES = 15;

    public function __construct(
        private readonly AuditLogService $audit,
        private readonly UserSessionRevocationService $sessions,
    ) {}

    public function createRequest(User $merchant, ?string $ip = null, ?string $agent = null): MerchantRecoveryRequest
    {
        if (! $this->isRecoverableMerchant($merchant)) {
            throw ValidationException::withMessages(['user' => 'Akun merchant tidak dapat mengajukan recovery.']);
        }

        return DB::transaction(function () use ($merchant, $ip, $agent): MerchantRecoveryRequest {
            $locked = User::query()->whereKey($merchant->id)->lockForUpdate()->firstOrFail();
            MerchantRecoveryRequest::query()
                ->where('user_id', $locked->id)
                ->where('status', 'pending')
                ->update(['status' => 'expired', 'updated_at' => now()]);

            $recovery = MerchantRecoveryRequest::create([
                'user_id' => $locked->id,
                'token_digest' => $this->placeholderDigest(),
                'status' => 'pending',
                'issued_at' => now(),
                'expires_at' => now()->addHours(self::REQUEST_TTL_HOURS),
            ]);
            $this->audit->recordMerchant('merchant.recovery_requested', $locked, $locked, [], [
                'recovery_request_id' => $recovery->id,
                'expires_at' => $recovery->expires_at->utc()->toIso8601String(),
                'token_issued' => false,
            ], $ip, $agent);

            return $recovery->fresh();
        });
    }

    /**
     * @return array{recovery: MerchantRecoveryRequest, token: string, delivery_method: string}
     */
    public function issueForMerchant(
        int $merchantId,
        User $actor,
        string $deliveryMethod = 'manual',
        ?string $note = null,
        ?string $ip = null,
        ?string $agent = null,
    ): array {
        $this->assertSuperAdmin($actor);

        return DB::transaction(function () use ($merchantId, $actor, $deliveryMethod, $note, $ip, $agent): array {
            $merchant = $this->lockRecoverableMerchant($merchantId);
            $this->expireActiveTokens((int) $merchant->id);

            $token = $this->generateToken();
            $recovery = MerchantRecoveryRequest::create([
                'user_id' => $merchant->id,
                'token_digest' => $this->digest($token),
                'status' => 'approved',
                'issued_at' => now(),
                'expires_at' => $this->tokenExpiresAt(),
                'approved_by_user_id' => $actor->id,
            ]);
            $this->auditIssuance(
                AuditLogService::MERCHANT_RECOVERY_TOKEN_ISSUED,
                $recovery,
                $merchant,
                $actor,
                $deliveryMethod,
                $note,
                $ip,
                $agent,
            );

            return [
                'recovery' => $recovery->fresh(),
                'token' => $token,
                'delivery_method' => $deliveryMethod,
            ];
        });
    }

    /**
     * @return array{recovery: MerchantRecoveryRequest, token: string, delivery_method: string}
     */
    public function issueForRequest(
        MerchantRecoveryRequest $recovery,
        User $actor,
        string $deliveryMethod = 'manual',
        ?string $note = null,
        ?string $ip = null,
        ?string $agent = null,
    ): array {
        $this->assertSuperAdmin($actor);

        return DB::transaction(function () use ($recovery, $actor, $deliveryMethod, $note, $ip, $agent): array {
            $request = MerchantRecoveryRequest::query()->findOrFail($recovery->id);
            $merchant = $this->lockRecoverableMerchant((int) $request->user_id);
            $locked = MerchantRecoveryRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['recovery' => 'Permintaan recovery tidak dapat diterbitkan ulang pada status ini.']);
            }

            $this->expireActiveTokens((int) $merchant->id);
            $token = $this->generateToken();
            $locked->update([
                'token_digest' => $this->digest($token),
                'status' => 'approved',
                'issued_at' => now(),
                'expires_at' => $this->tokenExpiresAt(),
                'used_at' => null,
                'approved_by_user_id' => $actor->id,
                'rejection_reason' => null,
            ]);
            $this->auditIssuance(
                AuditLogService::MERCHANT_RECOVERY_TOKEN_ISSUED,
                $locked->fresh(),
                $merchant,
                $actor,
                $deliveryMethod,
                $note,
                $ip,
                $agent,
            );

            return [
                'recovery' => $locked->fresh(),
                'token' => $token,
                'delivery_method' => $deliveryMethod,
            ];
        });
    }

    /**
     * @return array{recovery: MerchantRecoveryRequest, token: string, delivery_method: string}
     */
    public function reissue(
        MerchantRecoveryRequest $recovery,
        User $actor,
        string $deliveryMethod = 'manual',
        ?string $note = null,
        ?string $ip = null,
        ?string $agent = null,
    ): array {
        $this->assertSuperAdmin($actor);

        return DB::transaction(function () use ($recovery, $actor, $deliveryMethod, $note, $ip, $agent): array {
            $request = MerchantRecoveryRequest::query()->findOrFail($recovery->id);
            $merchant = $this->lockRecoverableMerchant((int) $request->user_id);
            $locked = MerchantRecoveryRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, ['used', 'rejected'], true)) {
                throw ValidationException::withMessages(['recovery' => 'Permintaan recovery tidak dapat diterbitkan ulang pada status ini.']);
            }

            $this->expireActiveTokens((int) $merchant->id);
            $locked->refresh();
            $token = $this->generateToken();
            $locked->update([
                'token_digest' => $this->digest($token),
                'status' => 'approved',
                'issued_at' => now(),
                'expires_at' => $this->tokenExpiresAt(),
                'used_at' => null,
                'approved_by_user_id' => $actor->id,
                'rejection_reason' => null,
            ]);
            $this->auditIssuance(
                AuditLogService::MERCHANT_RECOVERY_TOKEN_REISSUED,
                $locked->fresh(),
                $merchant,
                $actor,
                $deliveryMethod,
                $note,
                $ip,
                $agent,
            );

            return [
                'recovery' => $locked->fresh(),
                'token' => $token,
                'delivery_method' => $deliveryMethod,
            ];
        });
    }

    public function revoke(
        MerchantRecoveryRequest $recovery,
        User $actor,
        ?string $reason = null,
        ?string $ip = null,
        ?string $agent = null,
    ): MerchantRecoveryRequest {
        $this->assertSuperAdmin($actor);

        return DB::transaction(function () use ($recovery, $actor, $reason, $ip, $agent): MerchantRecoveryRequest {
            $request = MerchantRecoveryRequest::query()->findOrFail($recovery->id);
            $merchant = $this->lockRecoverableMerchant((int) $request->user_id);
            $locked = MerchantRecoveryRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'approved') {
                throw ValidationException::withMessages(['recovery' => 'Permintaan recovery tidak memiliki token aktif.']);
            }

            $locked->update(['status' => 'expired']);
            $this->audit->recordPlatform(AuditLogService::MERCHANT_RECOVERY_TOKEN_REVOKED, MerchantRecoveryRequest::class, (int) $locked->id, $actor, [], [
                'recovery_request_id' => (int) $locked->id,
                'target_user_id' => (int) $merchant->id,
                'store_id' => (int) $merchant->store_id,
                'reason' => $this->audit->redactSensitiveText($reason),
            ], $ip, $agent);

            return $locked->fresh();
        });
    }

    public function approve(
        MerchantRecoveryRequest $recovery,
        User $actor,
        string $deliveryMethod = 'manual',
        ?string $note = null,
        ?string $ip = null,
        ?string $agent = null,
    ): array {
        return $this->issueForRequest($recovery, $actor, $deliveryMethod, $note, $ip, $agent);
    }

    public function reject(MerchantRecoveryRequest $recovery, string $reason, User $actor, ?string $ip = null, ?string $agent = null): MerchantRecoveryRequest
    {
        $this->assertSuperAdmin($actor);

        return DB::transaction(function () use ($recovery, $reason, $actor, $ip, $agent): MerchantRecoveryRequest {
            $locked = MerchantRecoveryRequest::query()->whereKey($recovery->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['recovery' => 'Permintaan recovery sudah diproses.']);
            }
            $redactedReason = $this->audit->redactSensitiveText($reason);

            $locked->update(['status' => 'rejected', 'approved_by_user_id' => $actor->id, 'rejection_reason' => $redactedReason]);
            $this->audit->recordPlatform('merchant.recovery_rejected', MerchantRecoveryRequest::class, $locked->id, $actor, [], [
                'user_id' => $locked->user_id,
                'request_id' => $locked->id,
                'reason' => $redactedReason,
            ], $ip, $agent);

            return $locked->fresh();
        });
    }

    public function complete(string $token, string $password, ?string $ip = null, ?string $agent = null): User
    {
        $digest = $this->digest($token);

        try {
            return DB::transaction(function () use ($digest, $password, $ip, $agent): User {
                $request = MerchantRecoveryRequest::query()->where('token_digest', $digest)->first();
                if ($request === null) {
                    throw $this->invalidToken();
                }

                $user = User::withTrashed()->whereKey($request->user_id)->lockForUpdate()->first();
                if (! $user instanceof User) {
                    throw $this->invalidToken();
                }

                $locked = MerchantRecoveryRequest::query()->whereKey($request->id)->lockForUpdate()->first();
                if (! $locked instanceof MerchantRecoveryRequest
                    || ! hash_equals((string) $locked->token_digest, $digest)
                    || $locked->status !== 'approved'
                    || $locked->expires_at->isPast()) {
                    throw $this->invalidToken();
                }

                if (! $this->isRecoverableMerchant($user)) {
                    throw $this->invalidToken();
                }

                $user->password = Hash::make($password);
                $user->save();
                $locked->update(['status' => 'used', 'used_at' => now()]);

                MerchantRecoveryRequest::query()
                    ->where('user_id', $user->id)
                    ->where('status', 'approved')
                    ->whereKeyNot($locked->id)
                    ->update(['status' => 'expired', 'updated_at' => now()]);

                $rotated = $this->sessions->rotateCredentials($user, null);
                $this->audit->recordMerchant('merchant.recovery_completed', $rotated, $rotated, [], [
                    'recovery_request_id' => (int) $locked->id,
                ], $ip, $agent);

                return $rotated;
            });
        } catch (ValidationException $exception) {
            $this->recordCompletionFailure($digest, $ip, $agent);

            throw $exception;
        }
    }

    public function digest(string $token): string
    {
        return hash_hmac('sha256', $token, $this->pepper());
    }

    private function generateToken(): string
    {
        return Str::upper(bin2hex(random_bytes(32)));
    }

    private function placeholderDigest(): string
    {
        return $this->digest($this->generateToken());
    }

    private function pepper(): string
    {
        $pepper = (string) config('services.tapzy.recovery_pepper');
        if ($pepper === '') {
            throw new \RuntimeException('TAPZY_RECOVERY_PEPPER belum dikonfigurasi.');
        }

        return $pepper;
    }

    private function tokenTtlMinutes(): int
    {
        return max(1, (int) config('services.tapzy.recovery_token_ttl_minutes', self::DEFAULT_TOKEN_TTL_MINUTES));
    }

    private function tokenExpiresAt(): Carbon
    {
        return now()->addMinutes($this->tokenTtlMinutes());
    }

    private function invalidToken(): ValidationException
    {
        return ValidationException::withMessages(['token' => 'Token recovery tidak valid atau sudah kedaluwarsa.']);
    }

    private function isRecoverableMerchant(User $user): bool
    {
        if ($user->role !== 'merchant' || $user->trashed() || $user->store_id === null) {
            return false;
        }

        $store = Store::withTrashed()->whereKey($user->store_id)->first();

        return $store !== null && ! $store->trashed();
    }

    private function lockRecoverableMerchant(int $merchantId): User
    {
        $merchant = User::withTrashed()->whereKey($merchantId)->lockForUpdate()->first();
        if (! $merchant instanceof User || ! $this->isRecoverableMerchant($merchant)) {
            throw ValidationException::withMessages(['merchant' => 'Akun merchant tidak dapat dipulihkan.']);
        }

        return $merchant;
    }

    private function expireActiveTokens(int $userId): void
    {
        MerchantRecoveryRequest::query()
            ->where('user_id', $userId)
            ->where('status', 'approved')
            ->update(['status' => 'expired', 'updated_at' => now()]);
    }

    private function assertSuperAdmin(User $actor): void
    {
        abort_unless(
            $actor->exists
                && $actor->getKey() !== null
                && ! $actor->trashed()
                && $actor->role === 'super_admin'
                && $actor->store_id === null
                && User::query()->whereKey($actor->getKey())
                    ->where('role', 'super_admin')
                    ->whereNull('store_id')
                    ->exists(),
            403,
        );
    }

    private function auditIssuance(
        string $action,
        MerchantRecoveryRequest $recovery,
        User $merchant,
        User $actor,
        string $deliveryMethod,
        ?string $note,
        ?string $ip,
        ?string $agent,
    ): void {
        $this->audit->recordPlatform($action, MerchantRecoveryRequest::class, (int) $recovery->id, $actor, [], [
            'recovery_request_id' => (int) $recovery->id,
            'target_user_id' => (int) $merchant->id,
            'store_id' => (int) $merchant->store_id,
            'expires_at' => $recovery->expires_at?->utc()->toIso8601String(),
            'delivery_method' => $deliveryMethod,
            'note' => $this->audit->redactSensitiveText($note),
        ], $ip, $agent);
    }

    private function recordCompletionFailure(string $digest, ?string $ip, ?string $agent): void
    {
        try {
            $request = MerchantRecoveryRequest::query()->select(['id', 'user_id'])->where('token_digest', $digest)->first();
            $storeId = $request === null ? null : User::withTrashed()->whereKey($request->user_id)->value('store_id');

            $log = new AuditLog;
            $log->store_id = $storeId !== null ? (int) $storeId : null;
            $log->user_id = null;
            $log->action = AuditLogService::MERCHANT_RECOVERY_FAILED;
            $log->entity_type = MerchantRecoveryRequest::class;
            $log->entity_id = $request?->id;
            $log->old_values = null;
            $log->new_values = ['reason' => 'invalid_or_unavailable'];
            $log->ip_address = $ip;
            $log->user_agent = $agent;
            $log->save();
        } catch (\Throwable) {
            return;
        }
    }
}
