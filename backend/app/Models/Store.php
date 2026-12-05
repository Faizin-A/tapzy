<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

#[Fillable([
    'name',
    'store_code',
    'slug',
    'description',
    'phone',
    'address',
    'google_maps_url',
    'avg_service_time',
    'queue_prefix',
    'ordering_mode',
    'is_active',
    'expires_at',
    'trial_used_at',
])]
class Store extends Model
{
    use SoftDeletes;

    protected static function booted(): void
    {
        static::creating(function (Store $store): void {
            if (! Schema::hasColumn($store->getTable(), 'store_code')
                || is_string($store->store_code) && $store->store_code !== '') {
                return;
            }

            if (DB::getDriverName() === 'mysql') {
                $updated = DB::table('store_code_sequences')
                    ->where('id', 1)
                    ->update(['next_code' => DB::raw('LAST_INSERT_ID(next_code + 1)')]);

                if ($updated !== 1) {
                    throw new \RuntimeException('Store code sequence is not initialized.');
                }

                $nextCode = (int) DB::selectOne('SELECT LAST_INSERT_ID() AS next_code')->next_code;
                $store->store_code = sprintf('TAPZY-%03d', $nextCode - 1);

                return;
            }

            $sequence = DB::table('store_code_sequences')->where('id', 1)->lockForUpdate()->first();
            if ($sequence === null) {
                throw new \RuntimeException('Store code sequence is not initialized.');
            }

            $store->store_code = sprintf('TAPZY-%03d', $sequence->next_code);
            DB::table('store_code_sequences')->where('id', 1)->update(['next_code' => $sequence->next_code + 1]);
        });
    }

    protected function casts(): array
    {
        return [
            'avg_service_time' => 'integer',
            'is_active' => 'boolean',
            'expires_at' => UtcDateTime::class,
            'trial_used_at' => 'datetime',
        ];
    }

    /**
     * Limit the query to stores that have not passed their expiry date.
     */
    public function scopeNotExpired(Builder $query): Builder
    {
        return $query->where('expires_at', '>', now()->utc()->format('Y-m-d H:i:s'));
    }

    /**
     * Limit the query to stores whose expiry date has passed.
     */
    public function scopeExpired(Builder $query): Builder
    {
        return $query->where(function (Builder $query): void {
            $query->where('expires_at', '<=', now()->utc()->format('Y-m-d H:i:s'))
                ->orWhereNull('expires_at');
        });
    }

    /**
     * Limit the query to stores expiring within the given number of days.
     */
    public function scopeExpiringWithin(Builder $query, int $days): Builder
    {
        return $query
            ->where('expires_at', '>', now()->utc()->format('Y-m-d H:i:s'))
            ->where('expires_at', '<=', now()->addDays($days)->utc()->format('Y-m-d H:i:s'));
    }

    /**
     * Determine whether the store has passed its expiry date.
     *
     * A missing expiry is treated as expired (fail-closed).
     */
    public function isExpired(): bool
    {
        if ($this->expires_at === null) {
            return true;
        }

        return $this->expires_at->lessThanOrEqualTo(now());
    }

    /**
     * Determine whether the store is active and available.
     *
     * The store expiry is an administrative warning signal. Subscription
     * capability is checked separately by SubscriptionService.
     */
    public function isOperational(): bool
    {
        return ! $this->trashed() && $this->is_active;
    }

    /**
     * Determine whether the store expires within the given number of days.
     */
    public function isExpiringSoon(int $days = 7): bool
    {
        if ($this->expires_at === null || $this->isExpired()) {
            return false;
        }

        return $this->expires_at->lessThanOrEqualTo(now()->addDays($days));
    }

    /**
     * Get the users assigned to the store.
     *
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Get the primary merchant account for the store.
     *
     * @return HasOne<User, $this>
     */
    public function primaryMerchant(): HasOne
    {
        return $this->hasOne(User::class)->where('role', 'merchant')->where('is_primary', true);
    }

    /**
     * Get the current subscription for the store.
     *
     * @return HasOne<StoreSubscription, $this>
     */
    public function currentSubscription(): HasOne
    {
        return $this->hasOne(StoreSubscription::class)->where('is_current', true);
    }

    /**
     * Get all subscription records for the store.
     *
     * @return HasMany<StoreSubscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(StoreSubscription::class);
    }

    /**
     * Get the NFC cards assigned to the store.
     *
     * @return HasMany<NfcCard, $this>
     */
    public function nfcCards(): HasMany
    {
        return $this->hasMany(NfcCard::class);
    }

    /**
     * Get the queue sessions opened by the store.
     *
     * @return HasMany<QueueSession, $this>
     */
    public function queueSessions(): HasMany
    {
        return $this->hasMany(QueueSession::class);
    }

    /**
     * Get the queues belonging to the store.
     *
     * @return HasMany<Queue, $this>
     */
    public function queues(): HasMany
    {
        return $this->hasMany(Queue::class);
    }

    /**
     * Get the products owned by the store.
     *
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Get the orders received by the store.
     *
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Get audit logs associated with the store.
     *
     * @return HasMany<AuditLog, $this>
     */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    /** @return HasMany<MerchantNotification, $this> */
    public function notifications(): HasMany
    {
        return $this->hasMany(MerchantNotification::class);
    }
}
