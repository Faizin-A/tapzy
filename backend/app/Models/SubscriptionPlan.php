<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['code', 'name', 'description', 'billing_period', 'price_amount', 'currency', 'is_active', 'sort_order'])]
class SubscriptionPlan extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'price_amount' => 'decimal:2',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** @return HasMany<SubscriptionPlanLimit, $this> */
    public function limits(): HasMany
    {
        return $this->hasMany(SubscriptionPlanLimit::class);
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
