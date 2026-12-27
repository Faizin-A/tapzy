<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['code', 'name', 'description', 'billing_period', 'price_amount', 'price_monthly', 'price_yearly', 'currency', 'is_active', 'sort_order'])]
class SubscriptionPlan extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'price_amount' => 'decimal:2',
            'price_monthly' => 'decimal:2',
            'price_yearly' => 'decimal:2',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function priceForPeriod(string $billingPeriod): float
    {
        $configured = $billingPeriod === 'yearly' ? $this->price_yearly : $this->price_monthly;

        if ($configured !== null && (float) $configured > 0) {
            return (float) $configured;
        }

        if ($this->billing_period === $billingPeriod && (float) $this->price_amount > 0) {
            return (float) $this->price_amount;
        }

        return 0.0;
    }

    /** @return HasMany<SubscriptionPlanLimit, $this> */
    public function limits(): HasMany
    {
        return $this->hasMany(SubscriptionPlanLimit::class, 'plan_id');
    }

    /** @return HasMany<StoreSubscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(StoreSubscription::class);
    }

    /** @return HasMany<SubscriptionPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }
}
