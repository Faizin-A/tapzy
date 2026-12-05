<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['platform_order_id', 'description', 'status', 'idempotency_key', 'store_id', 'merchant_user_id', 'nfc_card_id', 'failure_reason', 'cancellation_reason', 'provisioned_at', 'cancelled_at'])]
class PlatformOrderItem extends Model
{
    public function order(): BelongsTo
    {
        return $this->belongsTo(PlatformOrder::class, 'platform_order_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'merchant_user_id');
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(NfcCard::class, 'nfc_card_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(PlatformProvisioningAttempt::class);
    }

    public function activationCodes(): HasMany
    {
        return $this->hasMany(ActivationCode::class);
    }

    public function currentCode(): HasOne
    {
        return $this->hasOne(PlatformOrderItemCurrentCode::class);
    }

    public function artifacts(): HasMany
    {
        return $this->hasMany(FulfillmentArtifact::class);
    }

    public function shipmentItem(): HasOne
    {
        return $this->hasOne(ShipmentItem::class);
    }
}
