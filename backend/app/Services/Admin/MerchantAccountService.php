<?php

namespace App\Services\Admin;

use App\Models\Store;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Auth\UserSessionRevocationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MerchantAccountService
{
    public function __construct(
        private readonly AuditLogService $audit,
        private readonly UserSessionRevocationService $sessions,
    ) {}

    public function create(array $data, User $actor, ?string $ip = null, ?string $agent = null): User
    {
        $this->assertSuperAdmin($actor);

        return DB::transaction(function () use ($data, $actor, $ip, $agent): User {
            $store = Store::query()->whereKey($data['store_id'])->lockForUpdate()->firstOrFail();
            $makePrimary = (bool) ($data['is_primary'] ?? false);
            if ($makePrimary) {
                $this->clearPrimary($store->id, null, $actor, $ip, $agent);
            }

            $merchant = new User;
            $merchant->fill([
                'name' => $data['name'],
                'username' => $data['username'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);
            $merchant->role = 'merchant';
            $merchant->store_id = $store->id;
            $merchant->is_primary = $makePrimary;
            $merchant->save();
            $this->audit->recordMerchant(AuditLogService::MERCHANT_CREATED, $merchant, $actor, [], $this->audit->merchantSnapshot($merchant), $ip, $agent);

            return $merchant->fresh('store');
        });
    }

    public function update(User $merchant, array $data, User $actor, ?string $ip = null, ?string $agent = null): User
    {
        $this->assertSuperAdmin($actor);
        if ($merchant->role !== 'merchant') {
            abort(404);
        }

        return DB::transaction(function () use ($merchant, $data, $actor, $ip, $agent): User {
            $locked = User::withTrashed()->whereKey($merchant->id)->lockForUpdate()->firstOrFail();
            if ($locked->trashed()) {
                throw ValidationException::withMessages(['merchant' => 'Akun merchant sudah diarsipkan.']);
            }
            $old = $this->audit->merchantSnapshot($locked);
            $oldStoreId = (int) $locked->store_id;
            $newStoreId = (int) ($data['store_id'] ?? $oldStoreId);
            Store::query()->whereKey($newStoreId)->lockForUpdate()->firstOrFail();
            $locked->fill(array_intersect_key($data, array_flip(['name', 'username', 'email'])));
            if (array_key_exists('store_id', $data)) {
                $locked->store_id = $newStoreId;
            }

            if (array_key_exists('is_primary', $data)) {
                if ($data['is_primary']) {
                    $this->clearPrimary($newStoreId, $locked->id, $actor, $ip, $agent);
                    $locked->is_primary = true;
                } elseif ($locked->is_primary) {
                    $locked->is_primary = false;
                }
            } elseif ($newStoreId !== $oldStoreId && $locked->is_primary) {
                $locked->is_primary = false;
            }

            if (! $locked->isDirty()) {
                return $locked->fresh('store');
            }
            $credentialsChanged = $locked->isDirty(['username', 'email']);
            $locked->save();
            if ($credentialsChanged) {
                $this->sessions->rotateCredentials($locked, null);
            }
            $action = $locked->wasChanged('is_primary') ? 'merchant.primary_changed' : AuditLogService::MERCHANT_UPDATED;
            $this->audit->recordMerchant($action, $locked, $actor, $old, $this->audit->merchantSnapshot($locked), $ip, $agent);

            return $locked->fresh('store');
        });
    }

    public function setActive(User $merchant, bool $active, User $actor, ?string $ip = null, ?string $agent = null): User
    {
        $this->assertSuperAdmin($actor);
        if ($merchant->role !== 'merchant') {
            abort(404);
        }

        return DB::transaction(function () use ($merchant, $active, $actor, $ip, $agent): User {
            $locked = User::withTrashed()->whereKey($merchant->id)->lockForUpdate()->firstOrFail();
            $wasActive = ! $locked->trashed();
            if ($active === $wasActive) {
                return $locked->fresh('store');
            }
            $old = $this->audit->merchantSnapshot($locked);
            Store::query()->withTrashed()->whereKey($locked->store_id)->lockForUpdate()->firstOrFail();
            if ($active) {
                $store = Store::query()->find($locked->store_id);
                if (! $store?->isOperational()) {
                    throw ValidationException::withMessages(['store_id' => 'Toko harus aktif dan belum kedaluwarsa.']);
                }
                if ($locked->is_primary) {
                    $primaryBefore = $this->audit->merchantSnapshot($locked);
                    $locked->is_primary = false;
                    $locked->save();
                    $this->audit->recordMerchant('merchant.primary_changed', $locked, $actor, $primaryBefore, $this->audit->merchantSnapshot($locked), $ip, $agent);
                }
                $locked->restore();
                $action = AuditLogService::MERCHANT_ACTIVATED;
            } else {
                if ($locked->is_primary) {
                    $primaryBefore = $this->audit->merchantSnapshot($locked);
                    $locked->is_primary = false;
                    $locked->save();
                    $this->audit->recordMerchant('merchant.primary_changed', $locked, $actor, $primaryBefore, $this->audit->merchantSnapshot($locked), $ip, $agent);
                }
                $locked->delete();
                $action = AuditLogService::MERCHANT_DEACTIVATED;
            }
            $this->audit->recordMerchant($action, $locked, $actor, $old, $this->audit->merchantSnapshot($locked), $ip, $agent);

            return User::withTrashed()->with('store')->findOrFail($locked->id);
        });
    }

    public function resetPassword(User $merchant, string $password, User $actor, ?string $ip = null, ?string $agent = null): void
    {
        $this->assertSuperAdmin($actor);
        if ($merchant->role !== 'merchant' || $merchant->trashed()) {
            abort(404);
        }
        $merchant->password = $password;
        $merchant->save();
        $this->sessions->rotateCredentials($merchant, null);
        $this->audit->recordMerchant(AuditLogService::MERCHANT_PASSWORD_RESET, $merchant, $actor, [], ['password_reset' => true], $ip, $agent);
    }

    public function permanentlyDeleteIfUnreferenced(User $merchant, User $actor, ?string $ip = null, ?string $agent = null): void
    {
        $this->assertSuperAdmin($actor);
        if ($merchant->role !== 'merchant') {
            abort(404);
        }
        DB::transaction(function () use ($merchant, $actor, $ip, $agent): void {
            $locked = User::withTrashed()->whereKey($merchant->id)->lockForUpdate()->firstOrFail();
            Store::withTrashed()->whereKey($locked->store_id)->lockForUpdate()->firstOrFail();
            $hasHistory = DB::table('queue_status_histories')->where('changed_by_user_id', $locked->id)->exists()
                || DB::table('audit_logs')->where('user_id', $locked->id)->exists()
                || DB::table('merchant_notifications')->where('recipient_user_id', $locked->id)->exists();
            if ($hasHistory) {
                throw ValidationException::withMessages(['merchant' => 'Akun memiliki histori atau notifikasi; gunakan arsip/nonaktifkan.']);
            }

            if ($locked->is_primary) {
                $primaryBefore = $this->audit->merchantSnapshot($locked);
                $locked->is_primary = false;
                $locked->save();
                $this->audit->recordMerchant('merchant.primary_changed', $locked, $actor, $primaryBefore, $this->audit->merchantSnapshot($locked), $ip, $agent);
            }
            $this->audit->recordMerchant('merchant.force_deleted', $locked, $actor, $this->audit->merchantSnapshot($locked), ['permanently_deleted' => true], $ip, $agent);
            $locked->forceDelete();
        });
    }

    public function promotePrimary(User $merchant, User $actor, ?string $ip = null, ?string $agent = null): User
    {
        $this->assertSuperAdmin($actor);
        if ($merchant->role !== 'merchant' || $merchant->trashed()) {
            abort(404);
        }

        return DB::transaction(function () use ($merchant, $actor, $ip, $agent): User {
            Store::query()->whereKey($merchant->store_id)->lockForUpdate()->firstOrFail();
            $locked = User::query()->whereKey($merchant->id)->lockForUpdate()->firstOrFail();
            if (! $locked->is_primary) {
                $old = $this->audit->merchantSnapshot($locked);
                $this->clearPrimary((int) $locked->store_id, $locked->id, $actor, $ip, $agent);
                $locked->is_primary = true;
                $locked->save();
                $this->audit->recordMerchant('merchant.primary_changed', $locked, $actor, $old, $this->audit->merchantSnapshot($locked), $ip, $agent);
            }

            return $locked->fresh('store');
        });
    }

    private function clearPrimary(int $storeId, ?int $exceptId, User $actor, ?string $ip, ?string $agent): void
    {
        $query = User::query()->where('store_id', $storeId)->where('role', 'merchant')->where('is_primary', true);
        if ($exceptId !== null) {
            $query->where('id', '<>', $exceptId);
        }
        foreach ($query->lockForUpdate()->get() as $previousPrimary) {
            $old = $this->audit->merchantSnapshot($previousPrimary);
            $previousPrimary->is_primary = false;
            $previousPrimary->save();
            $this->audit->recordMerchant('merchant.primary_changed', $previousPrimary, $actor, $old, $this->audit->merchantSnapshot($previousPrimary), $ip, $agent);
        }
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
}
