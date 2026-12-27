<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['store_id', 'plan_id', 'status', 'is_current', 'trial_ends_at', 'current_period_start', 'current_period_end', 'cancelled_at', 'suspended_at', 'suspended_reason', 'granted_by_user_id'])]
class StoreSubscription extends Model
{
    protected function casts(): array
    {
        return [
            'is_current' => 'boolean',
            'trial_ends_at' => 'datetime',
            'current_period_start' => 'datetime',
            'current_period_end' => 'datetime',
            'cancelled_at' => 'datetime',
            'suspended_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /** @return BelongsTo<SubscriptionPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }

    /** @return BelongsTo<User, $this> */
    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by_user_id');
    }

    /** @return HasMany<SubscriptionPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class, 'subscription_id');
    }

    public function isActive(): bool
    {
        if ($this->current_period_end === null) {
            return false;
        }

        if ($this->status === 'cancelled') {
            return $this->current_period_end->isFuture();
        }

        return in_array($this->status, ['trialing', 'active'], true)
            && $this->current_period_end->isFuture();
    }

    public function isTrial(): bool
    {
        return $this->status === 'trialing' && $this->plan_id === null;
    }
}
