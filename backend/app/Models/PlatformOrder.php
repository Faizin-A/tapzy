<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['order_number', 'status', 'payment_status', 'provisioning_status', 'created_by_user_id', 'recipient_name', 'recipient_phone', 'recipient_email', 'shipping_address'])]
class PlatformOrder extends Model
{
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PlatformOrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(PlatformOrderPayment::class);
    }

    public function effectivePayment(): HasOne
    {
        return $this->hasOne(PlatformOrderEffectivePayment::class);
    }

    public function shipment(): HasOne
    {
        return $this->hasOne(Shipment::class);
    }
}
